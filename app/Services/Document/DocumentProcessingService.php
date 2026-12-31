<?php

declare(strict_types=1);

namespace App\Services\Document;

use App\Core\Database;
use App\Jobs\ProcessDocumentJob;
use App\Jobs\ProcessEmbeddingJob;
use App\Jobs\ProcessPreviewJob;
use App\Services\AI\DocumentIntelligenceService;
use App\Services\Notification\NotificationService;
use App\Services\OCR\BrowserOcrService;
use App\Services\OCR\OcrService;
use App\Services\Queue\QueueKick;
use App\Services\Queue\QueueService;
use App\Services\Technical\TechnicalDocumentService;

final class DocumentProcessingService
{
    /** @var list<string> */
    public const STAGES = [
        'uploaded',
        'validating',
        'extracting',
        'ocr_processing',
        'analyzing',
        'metadata_generated',
        'indexing',
        'completed',
    ];

    public function __construct(
        private readonly DocumentService $documents = new DocumentService(),
        private readonly FormatInspector $inspector = new FormatInspector(),
        private readonly PageExtractor $pages = new PageExtractor(),
        private readonly MetadataService $metadata = new MetadataService(),
        private readonly QueueService $queue = new QueueService()
    ) {
    }

    public function enqueue(int $documentId, bool $force = false): void
    {
        $document = $this->documents->find($documentId);
        $status = (string) ($document['processing_status'] ?? 'uploaded');
        if ($document === null || $status === '' || $status === 'uploaded') {
            $this->ensureRun($documentId, 'uploaded', 'Menunggu pemrosesan.');
        }
        if (!$force && $status === 'completed') {
            return;
        }
        if (!$force && $this->hasPendingJob($documentId)) {
            QueueKick::dispatch();

            return;
        }
        $this->queue->push(ProcessPreviewJob::class, ['document_id' => $documentId], 'preview');
        $this->queue->push(ProcessDocumentJob::class, ['document_id' => $documentId, 'force' => $force], 'processing');
        QueueKick::dispatch();
    }

    public function run(int $documentId, bool $force = false): void
    {
        $document = $this->documents->find($documentId);
        if ($document === null) {
            throw new \RuntimeException('Dokumen pemrosesan tidak ditemukan.');
        }
        if (!$force && ($document['processing_status'] ?? '') === 'completed') {
            return;
        }
        if (($document['processing_status'] ?? '') === 'cancelled') {
            return;
        }
        if ($force) {
            Database::connection()->prepare('DELETE FROM document_processing_logs WHERE document_id = :id')->execute(['id' => $documentId]);
        }

        $this->ensureRun($documentId, 'validating', 'Memeriksa format dokumen.');
        if ($this->isCancelled($documentId)) {
            return;
        }
        $this->stage($documentId, 'validating', function () use ($documentId, $document): array {
            $path = $this->documents->originalPath($documentId);
            $info = $this->inspector->inspect($path, (string) $document['extension'], (string) $document['mime_type']);
            if ($info['integrity'] !== 'ok') {
                throw new \App\Jobs\PermanentJobException('Integritas berkas tidak sesuai dengan format yang dikenali.');
            }
            $duplicate = $this->findDuplicate($documentId, (string) $info['checksum']);
            Database::connection()->prepare(
                'UPDATE documents SET page_count = :page_count, text_kind = :text_kind, checksum_sha256 = :checksum, duplicate_of_id = :duplicate_of_id, language = COALESCE(language, :language), updated_at = :updated_at WHERE id = :id'
            )->execute([
                'page_count' => $info['page_count'],
                'text_kind' => $info['text_kind'],
                'checksum' => $info['checksum'],
                'duplicate_of_id' => $duplicate,
                'language' => 'id',
                'updated_at' => date('Y-m-d H:i:s'),
                'id' => $documentId,
            ]);

            return $info + ['duplicate_of_id' => $duplicate];
        });

        $document = $this->documents->find($documentId) ?? $document;
        $needsOcr = in_array((string) ($document['text_kind'] ?? ''), ['scan', 'image'], true)
            || in_array((string) $document['extension'], ['jpg', 'jpeg', 'png', 'tif', 'tiff', 'webp'], true)
            || ((string) $document['extension'] === 'pdf' && (new OcrService())->usesBrowser());

        $this->stage($documentId, 'extracting', function () use ($documentId, $document): array {
            $extracted = $this->pages->extract(
                $this->documents->originalPath($documentId),
                (string) $document['extension'],
                (string) config('ocr.language', 'ind+eng')
            );
            $this->storePages($documentId, (int) ($document['current_version_id'] ?? 0), $extracted['pages']);

            return ['engine' => $extracted['engine'], 'pages' => count($extracted['pages'])];
        });

        if ($this->isCancelled($documentId)) {
            return;
        }

        $browserOcr = new BrowserOcrService();
        if ($browserOcr->waitingForBrowser($documentId)) {
            $this->pauseForBrowser($documentId);

            return;
        }

        if ($needsOcr) {
            $this->stage($documentId, 'ocr_processing', function () use ($documentId, $document): array {
                $pages = $this->pageRows($documentId);
                $chars = 0;
                foreach ($pages as $page) {
                    $chars += (int) $page['char_count'];
                }
                $engine = (new OcrService())->usesBrowser() ? 'tesseract.js' : 'tesseract';
                $this->storeOcrResult($documentId, $pages, $engine);
                if ($chars === 0) {
                    throw new \RuntimeException('OCR tidak menghasilkan teks.');
                }
                NotificationService::send(
                    (int) $document['owner_id'],
                    'ocr',
                    'Pemindaian selesai',
                    (string) $document['title'],
                    '/documents/' . $documentId
                );

                return ['chars' => $chars, 'pages' => count($pages)];
            });
        } elseif (!$this->isCancelled($documentId) && !$this->stageCompleted($documentId, 'ocr_processing')) {
            $this->log($documentId, 'ocr_processing', 'completed', 'OCR tidak diperlukan untuk dokumen ini.');
            $this->storeOcrResult($documentId, $this->pageRows($documentId), 'extractor');
        }

        if ($this->isCancelled($documentId)) {
            return;
        }

        $this->stage($documentId, 'analyzing', function () use ($documentId): array {
            return (new DocumentIntelligenceService())->analyze($documentId, false);
        });

        $this->stage($documentId, 'metadata_generated', function () use ($documentId): array {
            Database::connection()->prepare('UPDATE documents SET needs_review = 1, updated_at = :updated_at WHERE id = :id')
                ->execute(['updated_at' => date('Y-m-d H:i:s'), 'id' => $documentId]);

            return ['review' => true];
        });

        $this->stage($documentId, 'indexing', function () use ($documentId, $document): array {
            $this->documents->reindex($documentId);
            $extension = strtolower((string) $document['extension']);
            if (in_array($extension, ['dxf', 'dwg', 'geojson', 'kml', 'kmz', 'svg', 'stl', 'obj', 'gltf', 'glb', 'ifc', 'shp', 'tif', 'tiff'], true)) {
                (new TechnicalDocumentService())->analyze($documentId);
            }
            $this->queue->push(ProcessEmbeddingJob::class, ['document_id' => $documentId], 'default');

            return ['indexed' => true];
        });

        if ($this->isCancelled($documentId)) {
            return;
        }

        $this->mark($documentId, 'completed', 'Hasil analisis siap diperiksa.');
        NotificationService::send((int) $document['owner_id'], 'processing', 'Dokumen siap diperiksa', (string) $document['title'], '/documents/' . $documentId . '/review');
        NotificationService::send((int) $document['owner_id'], 'upload', 'Pemrosesan dokumen selesai', (string) $document['title'], '/documents/' . $documentId);
    }

    public function resume(int $documentId): string
    {
        $ui = $this->uiState($documentId);
        if (in_array($ui['condition'], ['done', 'review'], true)) {
            return 'Dokumen sudah selesai diproses.';
        }
        if (!$ui['can_reprocess']) {
            $this->enqueue($documentId, false);

            return 'Dokumen sedang diproses.';
        }

        Database::connection()->prepare(
            'DELETE FROM document_processing_logs WHERE document_id = :id AND status = \'failed\''
        )->execute(['id' => $documentId]);
        $stage = $this->lastCompletedStage($documentId);
        $this->mark($documentId, $stage, 'Pemrosesan dilanjutkan dari tahap terakhir yang berhasil.', null, true);
        $this->enqueue($documentId, false);

        return 'Pemrosesan dilanjutkan dari tahap terakhir yang berhasil.';
    }

    public function cancel(int $documentId): string
    {
        if (!$this->uiState($documentId)['can_cancel']) {
            return 'Proses ini tidak dapat dibatalkan.';
        }
        $this->mark($documentId, 'cancelled', 'Pemrosesan dibatalkan. Anda dapat memproses ulang jika diperlukan.');
        Database::connection()->prepare(
            "UPDATE jobs SET cancelled_at = :cancelled_at, status = 'cancelled' WHERE payload LIKE :payload AND cancelled_at IS NULL"
        )->execute([
            'cancelled_at' => date('Y-m-d H:i:s'),
            'payload' => '%"document_id":' . $documentId . ',%',
        ]);
        Database::connection()->prepare(
            "UPDATE jobs SET cancelled_at = :cancelled_at, status = 'cancelled' WHERE payload LIKE :payload AND cancelled_at IS NULL"
        )->execute([
            'cancelled_at' => date('Y-m-d H:i:s'),
            'payload' => '%"document_id":' . $documentId . '}%',
        ]);

        return 'Pemrosesan dibatalkan. Anda dapat memproses ulang jika diperlukan.';
    }

    /** @return array<string, mixed> */
    public function uiState(int $documentId): array
    {
        $document = $this->documents->find($documentId);
        if ($document === null) {
            throw new \RuntimeException('Dokumen pemrosesan tidak ditemukan.');
        }
        $status = (string) ($document['processing_status'] ?? 'uploaded');
        $needsReview = (int) ($document['needs_review'] ?? 0) === 1;
        $runStatement = Database::connection()->prepare('SELECT * FROM document_processing WHERE document_id = :id');
        $runStatement->execute(['id' => $documentId]);
        $run = $runStatement->fetch() ?: [];
        $job = $this->latestJob($documentId);
        $staleSeconds = max(60, (int) config('queue.stale_seconds', 600));
        $heartbeat = strtotime((string) ($run['updated_at'] ?? $document['updated_at'] ?? '')) ?: 0;
        $jobAlive = false;
        $jobPending = false;
        if ($job !== null && empty($job['cancelled_at'])) {
            if (!empty($job['reserved_at'])) {
                $reserved = strtotime((string) $job['reserved_at']) ?: 0;
                $jobAlive = (time() - $reserved) < $staleSeconds;
            } else {
                $jobPending = true;
            }
        }
        $inFlight = in_array($status, self::STAGES, true) && $status !== 'completed';
        $waitingBrowser = (new BrowserOcrService())->waitingForBrowser($documentId);
        $stuck = $inFlight && !$waitingBrowser && !$jobAlive && !$jobPending && $heartbeat > 0 && (time() - $heartbeat) >= $staleSeconds;

        $jobBusy = $jobAlive || $jobPending;
        if ((in_array($status, ['failed', 'cancelled'], true) || $stuck) && !$jobBusy) {
            $condition = 'reprocess';
            $statusKey = 'reprocess';
            $message = $stuck
                ? 'Pemrosesan berhenti lebih lama dari biasanya. Silakan proses ulang.'
                : 'Pemrosesan gagal. Silakan proses ulang.';
            if ($status === 'cancelled') {
                $message = 'Pemrosesan dibatalkan. Silakan proses ulang jika dokumen masih diperlukan.';
            } elseif (!empty($document['processing_message']) && $status === 'failed') {
                $message = $this->friendlyFailure((string) $document['processing_message']);
                if (!str_contains(mb_strtolower($message), 'proses ulang')) {
                    $message .= ' Silakan proses ulang.';
                }
            }
        } elseif ($status === 'completed' && $needsReview) {
            $condition = 'review';
            $statusKey = 'needs_review';
            $message = 'Hasil analisis siap diperiksa.';
        } elseif ($status === 'completed') {
            $condition = 'done';
            $statusKey = 'completed';
            $message = (string) (($document['processing_message'] ?? '') !== '' ? $document['processing_message'] : 'Dokumen berhasil disimpan.');
        } elseif ($status === 'uploaded' && !$jobAlive) {
            $condition = 'waiting';
            $statusKey = 'waiting';
            $message = 'Menunggu pemrosesan.';
        } elseif ($waitingBrowser) {
            $condition = 'processing';
            $statusKey = 'processing';
            $message = (string) (($document['processing_message'] ?? '') !== ''
                ? $document['processing_message']
                : 'Menunggu peramban membaca pindaian. Biarkan halaman pemrosesan tetap terbuka.');
        } else {
            $condition = 'processing';
            $statusKey = 'processing';
            $message = (string) (($document['processing_message'] ?? '') !== ''
                ? $document['processing_message']
                : 'Dokumen sedang diproses.');
        }

        $primary = match ($condition) {
            'review' => ['label' => 'Tinjau hasil', 'href' => url('/documents/' . $documentId . '/review')],
            'reprocess' => ['label' => 'Proses ulang', 'href' => url('/documents/' . $documentId . '/processing/resume'), 'method' => 'post'],
            'done' => ['label' => 'Lihat dokumen', 'href' => url('/documents/' . $documentId)],
            default => ['label' => 'Lihat dokumen', 'href' => url('/documents/' . $documentId)],
        };

        return [
            'condition' => $condition,
            'status_key' => $statusKey,
            'status_label' => match ($condition) {
                'waiting' => 'Menunggu pemrosesan',
                'processing' => 'Sedang diproses',
                'review' => 'Perlu ditinjau',
                'done' => 'Selesai',
                default => 'Perlu diproses ulang',
            },
            'message' => $message,
            'hint' => $waitingBrowser
                ? 'OCR berjalan di peramban. Jika tab ditutup, buka kembali halaman ini untuk melanjutkan halaman yang belum selesai.'
                : ($condition === 'reprocess' ? 'Sistem akan melanjutkan dari tahap terakhir yang berhasil.' : ''),
            'primary' => $primary,
            'can_cancel' => in_array($condition, ['waiting', 'processing'], true),
            'can_reprocess' => $condition === 'reprocess',
            'needs_review' => $needsReview,
            'stuck' => $stuck,
            'backend_status' => $status,
        ];
    }

    /** @return array<string, mixed> */
    public function status(int $documentId): array
    {
        $document = $this->documents->findOrFail($documentId);
        $run = Database::connection()->prepare('SELECT * FROM document_processing WHERE document_id = :id');
        $run->execute(['id' => $documentId]);
        $logs = Database::connection()->prepare('SELECT * FROM document_processing_logs WHERE document_id = :id ORDER BY id ASC');
        $logs->execute(['id' => $documentId]);

        $ui = $this->uiState($documentId);

        return [
            'document_id' => $documentId,
            'status' => $document['processing_status'] ?? 'uploaded',
            'message' => $ui['message'],
            'needs_review' => (int) ($document['needs_review'] ?? 0) === 1,
            'ocr_status' => $document['ocr_status'] ?? '',
            'ai_status' => $document['ai_status'] ?? '',
            'ui' => $ui,
            'run' => $run->fetch() ?: null,
            'logs' => $logs->fetchAll(),
            'pages' => $this->pageRows($documentId),
            'ocr' => (new BrowserOcrService())->task($documentId),
        ];
    }

    public function pauseForBrowser(int $documentId): void
    {
        $pending = (new BrowserOcrService())->pendingPages($documentId);
        $total = max(count($this->pageRows($documentId)), 1);
        $done = $total - count($pending);
        $message = $done > 0
            ? 'OCR peramban tertunda. ' . $done . ' dari ' . $total . ' halaman sudah tersimpan. Buka halaman pemrosesan untuk melanjutkan.'
            : 'Menunggu peramban membaca pindaian. Biarkan halaman pemrosesan tetap terbuka.';
        $this->mark($documentId, 'ocr_processing', $message);
        Database::connection()->prepare('UPDATE documents SET ocr_status = :status WHERE id = :id')
            ->execute(['status' => 'processing', 'id' => $documentId]);
    }

    public function finishBrowserOcr(int $documentId): void
    {
        $document = $this->documents->find($documentId);
        if ($document === null) {
            throw new \RuntimeException('Dokumen pemrosesan tidak ditemukan.');
        }
        if ($this->isCancelled($documentId)) {
            return;
        }
        $browser = new BrowserOcrService();
        if ($browser->pendingPages($documentId) !== []) {
            throw new \RuntimeException('Masih ada halaman yang belum selesai dibaca.');
        }
        if ($this->stageCompleted($documentId, 'ocr_processing')) {
            $this->enqueue($documentId, false);

            return;
        }

        $pages = $this->pageRows($documentId);
        $chars = 0;
        foreach ($pages as $page) {
            $chars += (int) $page['char_count'];
        }
        $this->storeOcrResult($documentId, $pages, 'tesseract.js');
        $this->log($documentId, 'ocr_processing', 'completed', 'OCR peramban selesai.', [
            'chars' => $chars,
            'pages' => count($pages),
            'engine' => 'tesseract.js',
        ]);
        $this->mark(
            $documentId,
            'ocr_processing',
            $chars === 0 ? 'Tidak ada teks yang terbaca. Analisis dilanjutkan.' : 'Menyimpan hasil OCR.'
        );
        NotificationService::send(
            (int) $document['owner_id'],
            'ocr',
            'Pemindaian selesai',
            (string) $document['title'],
            '/documents/' . $documentId
        );
        $this->enqueue($documentId, false);
    }

    /** @return list<array<string, mixed>> */
    public function pageRows(int $documentId): array
    {
        $statement = Database::connection()->prepare('SELECT * FROM document_pages WHERE document_id = :id ORDER BY page_number ASC');
        $statement->execute(['id' => $documentId]);

        return $statement->fetchAll();
    }

    private function hasPendingJob(int $documentId): bool
    {
        return $this->latestJob($documentId) !== null;
    }

    /** @return array<string, mixed>|null */
    private function latestJob(int $documentId): ?array
    {
        $statement = Database::connection()->prepare(
            "SELECT * FROM jobs WHERE job_class = :class AND cancelled_at IS NULL AND (payload LIKE :comma OR payload LIKE :brace) ORDER BY id DESC LIMIT 1"
        );
        $statement->execute([
            'class' => ProcessDocumentJob::class,
            'comma' => '%"document_id":' . $documentId . ',%',
            'brace' => '%"document_id":' . $documentId . '}%',
        ]);
        $job = $statement->fetch();

        return $job === false ? null : $job;
    }

    private function stageLabel(string $stage): string
    {
        return match ($stage) {
            'validating' => 'memeriksa berkas',
            'extracting' => 'mengambil teks',
            'ocr_processing' => 'membaca pindaian',
            'analyzing' => 'menganalisis dokumen',
            'metadata_generated' => 'menyiapkan hasil tinjauan',
            'indexing' => 'menyiapkan pencarian',
            default => 'memproses dokumen',
        };
    }

    private function friendlyFailure(string $message): string
    {
        $map = [
            'ocr_processing' => 'membaca pindaian',
            'validating' => 'memeriksa berkas',
            'extracting' => 'mengambil teks',
            'analyzing' => 'menganalisis dokumen',
            'metadata_generated' => 'menyiapkan hasil tinjauan',
            'indexing' => 'menyiapkan pencarian',
        ];
        foreach ($map as $stage => $label) {
            $message = str_replace('Gagal pada tahap ' . $stage, 'Gagal saat ' . $label, $message);
        }

        return $message;
    }

    private function lastCompletedStage(int $documentId): string
    {
        $statement = Database::connection()->prepare(
            "SELECT stage FROM document_processing_logs WHERE document_id = :id AND status = 'completed' ORDER BY id DESC LIMIT 1"
        );
        $statement->execute(['id' => $documentId]);
        $stage = (string) ($statement->fetchColumn() ?: '');

        return in_array($stage, self::STAGES, true) ? $stage : 'uploaded';
    }

    private function findDuplicate(int $documentId, string $checksum): ?int
    {
        if ($checksum === '') {
            return null;
        }
        $statement = Database::connection()->prepare(
            'SELECT id FROM documents WHERE checksum_sha256 = :checksum AND id <> :id AND deleted_at IS NULL ORDER BY id ASC LIMIT 1'
        );
        $statement->execute(['checksum' => $checksum, 'id' => $documentId]);
        $id = $statement->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /**
     * @param callable(): array<string, mixed> $callback
     */
    private function stage(int $documentId, string $stage, callable $callback): void
    {
        if ($this->isCancelled($documentId) || $this->stageCompleted($documentId, $stage)) {
            return;
        }
        $this->mark($documentId, $stage, $this->stageMessage($stage));
        $started = date('Y-m-d H:i:s');
        try {
            $result = $callback();
            if ($this->isCancelled($documentId)) {
                $this->log($documentId, $stage, 'completed', $this->stageMessage($stage), $result, $started);

                return;
            }
            $this->log($documentId, $stage, 'completed', $this->stageMessage($stage), $result, $started);
        } catch (\Throwable $exception) {
            if ($this->isCancelled($documentId)) {
                return;
            }
            $this->log($documentId, $stage, 'failed', $exception->getMessage(), [], $started, $exception->getMessage());
            $this->mark($documentId, 'failed', 'Gagal saat ' . $this->stageLabel($stage) . '. ' . $exception->getMessage(), $exception->getMessage());
            NotificationService::send(
                (int) (($this->documents->find($documentId)['owner_id'] ?? 0)),
                'processing',
                'Pemrosesan dokumen gagal',
                $exception->getMessage(),
                '/documents/' . $documentId . '/processing'
            );
            throw $exception;
        }
    }

    private function stageCompleted(int $documentId, string $stage): bool
    {
        $statement = Database::connection()->prepare(
            "SELECT id FROM document_processing_logs WHERE document_id = :id AND stage = :stage AND status = 'completed' ORDER BY id DESC LIMIT 1"
        );
        $statement->execute(['id' => $documentId, 'stage' => $stage]);

        return (bool) $statement->fetchColumn();
    }

    private function currentStatus(int $documentId): string
    {
        $statement = Database::connection()->prepare('SELECT processing_status FROM documents WHERE id = :id');
        $statement->execute(['id' => $documentId]);

        return (string) ($statement->fetchColumn() ?: '');
    }

    private function isCancelled(int $documentId): bool
    {
        return $this->currentStatus($documentId) === 'cancelled';
    }

    private function ensureRun(int $documentId, string $status, string $message): void
    {
        Database::connection()->prepare(
            'INSERT INTO document_processing (document_id, status, current_stage, message, attempts, started_at, created_at, updated_at)
             VALUES (:document_id, :status, :current_stage, :message, 1, :started_at, :created_at, :updated_at)
             ON DUPLICATE KEY UPDATE status = VALUES(status), current_stage = VALUES(current_stage), message = VALUES(message), attempts = attempts + 1, updated_at = VALUES(updated_at)'
        )->execute([
            'document_id' => $documentId,
            'status' => $status,
            'current_stage' => $status,
            'message' => $message,
            'started_at' => date('Y-m-d H:i:s'),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $this->mark($documentId, $status, $message);
    }

    private function mark(int $documentId, string $status, string $message, ?string $error = null, bool $allowResume = false): void
    {
        if (!$allowResume && $status !== 'cancelled' && $this->isCancelled($documentId)) {
            return;
        }
        Database::connection()->prepare(
            'UPDATE documents SET processing_status = :status, processing_message = :message, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'status' => $status,
            'message' => mb_substr($message, 0, 255),
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $documentId,
        ]);
        Database::connection()->prepare(
            'UPDATE document_processing SET status = :status, current_stage = :current_stage, message = :message, error_message = :error_message, completed_at = :completed_at, updated_at = :updated_at WHERE document_id = :id'
        )->execute([
            'status' => $status,
            'current_stage' => $status,
            'message' => mb_substr($message, 0, 255),
            'error_message' => $error,
            'completed_at' => in_array($status, ['completed', 'failed', 'cancelled'], true) ? date('Y-m-d H:i:s') : null,
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $documentId,
        ]);
    }

    /** @param array<string, mixed> $result */
    private function log(int $documentId, string $stage, string $status, string $message, array $result = [], ?string $started = null, ?string $error = null): void
    {
        Database::connection()->prepare(
            'INSERT INTO document_processing_logs (document_id, stage, status, message, attempt, started_at, completed_at, error_message, result_json, created_at)
             VALUES (:document_id, :stage, :status, :message, 1, :started_at, :completed_at, :error_message, :result_json, :created_at)'
        )->execute([
            'document_id' => $documentId,
            'stage' => $stage,
            'status' => $status,
            'message' => mb_substr($message, 0, 255),
            'started_at' => $started ?? date('Y-m-d H:i:s'),
            'completed_at' => date('Y-m-d H:i:s'),
            'error_message' => $error,
            'result_json' => json_encode($result, JSON_UNESCAPED_UNICODE),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @param list<array<string, mixed>> $pages */
    private function storePages(int $documentId, int $versionId, array $pages): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
        $pdo->prepare('DELETE FROM document_pages WHERE document_id = :id')->execute(['id' => $documentId]);
        foreach ($pages as $page) {
            $pdo->prepare(
                'INSERT INTO document_pages (document_id, version_id, page_number, source, text, confidence, quality_notes, char_count, created_at, updated_at)
                 VALUES (:document_id, :version_id, :page_number, :source, :text, :confidence, :quality_notes, :char_count, :created_at, :updated_at)'
            )->execute([
                'document_id' => $documentId,
                'version_id' => $versionId ?: null,
                'page_number' => (int) $page['page_number'],
                'source' => $page['source'],
                'text' => $page['text'],
                'confidence' => $page['confidence'],
                'quality_notes' => $page['quality_notes'],
                'char_count' => (int) $page['char_count'],
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
        $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @param list<array<string, mixed>> $pages */
    private function storeOcrResult(int $documentId, array $pages, string $engine = 'tesseract'): void
    {
        $document = $this->documents->find($documentId);
        $text = [];
        $scores = [];
        foreach ($pages as $page) {
            $text[] = (string) $page['text'];
            if ($page['confidence'] !== null) {
                $scores[] = (float) $page['confidence'];
            }
        }
        $raw = trim(implode("\n\n", $text));
        $status = $raw === '' ? 'failed' : 'done';
        $pdo = Database::connection();
        $pdo->prepare('DELETE FROM ocr_results WHERE document_id = :id')->execute(['id' => $documentId]);
        $pdo->prepare(
            'INSERT INTO ocr_results (document_id, version_id, engine, language, status, page_count, confidence, raw_text, created_at, updated_at)
             VALUES (:document_id, :version_id, :engine, :language, :status, :page_count, :confidence, :raw_text, :created_at, :updated_at)'
        )->execute([
            'document_id' => $documentId,
            'version_id' => $document['current_version_id'] ?? null,
            'engine' => $engine,
            'language' => (string) config('ocr.language', 'ind+eng'),
            'status' => $status,
            'page_count' => count($pages),
            'confidence' => $scores === [] ? null : round(array_sum($scores) / count($scores), 2),
            'raw_text' => $raw,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $ocrId = (int) $pdo->lastInsertId();
        foreach ($pages as $page) {
            $pdo->prepare('INSERT INTO ocr_pages (ocr_result_id, page_number, text, confidence) VALUES (:ocr_result_id, :page_number, :text, :confidence)')
                ->execute([
                    'ocr_result_id' => $ocrId,
                    'page_number' => (int) $page['page_number'],
                    'text' => $page['text'],
                    'confidence' => $page['confidence'],
                ]);
        }
        $pdo->prepare('UPDATE documents SET ocr_status = :status WHERE id = :id')
            ->execute(['status' => $status, 'id' => $documentId]);
    }

    private function stageMessage(string $stage): string
    {
        return match ($stage) {
            'validating' => 'Memeriksa format dokumen.',
            'extracting' => 'Mengekstrak teks.',
            'ocr_processing' => 'Membaca halaman dengan OCR.',
            'analyzing' => 'Menganalisis isi menggunakan AI.',
            'metadata_generated' => 'Menghasilkan metadata.',
            'indexing' => 'Membuat indeks pencarian.',
            default => 'Memproses dokumen.',
        };
    }
}
