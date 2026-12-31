<?php

declare(strict_types=1);

namespace App\Services\OCR;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Exceptions\HttpException;
use App\Services\Access\AccessService;
use App\Services\Document\DocumentProcessingService;
use App\Services\Document\DocumentService;
use App\Services\Document\TiffRasterizer;

final class BrowserOcrService
{
    public const WAITING_NOTE = 'waiting_browser';
    public const DONE_NOTE = 'OCR peramban selesai.';
    public const NATIVE_NOTE = 'Teks digital diekstrak di peramban.';
    public const FAILED_NOTE = 'ocr_failed';

    private const MAX_PAGES = 500;
    private const MAX_PAGE_CHARS = 200000;
    private const MAX_TOTAL_CHARS = 2000000;

    public function __construct(
        private readonly DocumentService $documents = new DocumentService(),
        private readonly DocumentProcessingService $processing = new DocumentProcessingService(),
        private readonly OcrService $ocr = new OcrService(),
        private readonly TiffRasterizer $tiff = new TiffRasterizer()
    ) {
    }

    public function waitingForBrowser(int $documentId): bool
    {
        $document = $this->documents->find($documentId);
        if ($document === null) {
            return false;
        }
        $status = (string) ($document['processing_status'] ?? '');
        if (in_array($status, ['cancelled', 'failed', 'completed'], true)) {
            return false;
        }

        return $this->pendingPages($documentId) !== [];
    }

    /** @return array<string, mixed> */
    public function task(int $documentId): array
    {
        $document = $this->requireReadable($documentId);
        $pages = $this->processing->pageRows($documentId);
        $pending = [];
        $done = 0;
        foreach ($pages as $page) {
            if ($this->pageNeedsWork($page)) {
                $pending[] = (int) $page['page_number'];
            } else {
                $done++;
            }
        }

        $runId = $this->processingRunId($documentId);
        $extension = strtolower((string) ($document['extension'] ?? ''));

        return [
            'needed' => $pending !== [] && $this->ocr->usesBrowser(),
            'can_run' => $this->canWrite($document),
            'document_id' => $documentId,
            'job_id' => $runId,
            'status' => (string) ($document['processing_status'] ?? ''),
            'extension' => $extension,
            'mime' => (string) ($document['mime_type'] ?? ''),
            'page_count' => max(1, (int) ($document['page_count'] ?? count($pages) ?: 1)),
            'pages_done' => $done,
            'pages_pending' => $pending,
            'pages_total' => max(count($pages), (int) ($document['page_count'] ?? 1)),
            'language' => (string) config('ocr.language', 'ind+eng'),
            'file_url' => url('/documents/' . $documentId . '/preview'),
            'raster_url' => url('/documents/' . $documentId . '/ocr/raster'),
            'task_url' => url('/api/documents/' . $documentId . '/ocr'),
            'prepare_url' => url('/api/documents/' . $documentId . '/ocr/prepare'),
            'page_url' => url('/api/documents/' . $documentId . '/ocr/pages'),
            'complete_url' => url('/api/documents/' . $documentId . '/ocr/complete'),
            'heartbeat_url' => url('/api/documents/' . $documentId . '/ocr/heartbeat'),
            'assets' => [
                'tesseract' => url('assets/vendor/tesseract/tesseract.min.js'),
                'worker' => url('assets/vendor/tesseract/worker.min.js'),
                'core' => url('assets/vendor/tesseract/core/tesseract-core-simd-lstm.wasm.js'),
                'lang' => rtrim(url('assets/vendor/tesseract/lang'), '/'),
                'pdf' => url('assets/vendor/pdfjs/pdf.min.js'),
                'pdf_worker' => url('assets/vendor/pdfjs/pdf.worker.min.js'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function prepare(int $documentId, int $jobId, int $pageCount): array
    {
        $document = $this->requireWritable($documentId);
        $this->assertJob($documentId, $jobId);
        $this->assertWaiting($document);
        $pageCount = max(1, min(self::MAX_PAGES, $pageCount));

        $pdo = Database::connection();
        $existing = $this->processing->pageRows($documentId);
        $byNumber = [];
        foreach ($existing as $page) {
            $byNumber[(int) $page['page_number']] = $page;
        }

        $versionId = (int) ($document['current_version_id'] ?? 0);
        $now = date('Y-m-d H:i:s');
        for ($i = 1; $i <= $pageCount; $i++) {
            if (isset($byNumber[$i])) {
                continue;
            }
            $pdo->prepare(
                'INSERT INTO document_pages (document_id, version_id, page_number, source, text, confidence, quality_notes, char_count, created_at, updated_at)
                 VALUES (:document_id, :version_id, :page_number, :source, :text, :confidence, :quality_notes, :char_count, :created_at, :updated_at)'
            )->execute([
                'document_id' => $documentId,
                'version_id' => $versionId ?: null,
                'page_number' => $i,
                'source' => 'ocr',
                'text' => '',
                'confidence' => null,
                'quality_notes' => self::WAITING_NOTE,
                'char_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $pdo->prepare('UPDATE documents SET page_count = :page_count, updated_at = :updated_at WHERE id = :id')
            ->execute([
                'page_count' => $pageCount,
                'updated_at' => $now,
                'id' => $documentId,
            ]);
        $this->touch($documentId, 'Menyiapkan ' . $pageCount . ' halaman untuk OCR peramban.');

        return $this->task($documentId);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function savePage(int $documentId, array $payload): array
    {
        $document = $this->requireWritable($documentId);
        $jobId = (int) ($payload['job_id'] ?? 0);
        $this->assertJob($documentId, $jobId);
        $this->assertWaiting($document);

        $pageNumber = (int) ($payload['page_number'] ?? 0);
        $knownPages = max(1, (int) ($document['page_count'] ?? 1), count($this->processing->pageRows($documentId)));
        if ($pageNumber < 1 || $pageNumber > $knownPages || $pageNumber > self::MAX_PAGES) {
            throw new HttpException(422, 'Nomor halaman tidak valid.');
        }

        $text = (string) ($payload['text'] ?? '');
        if (mb_strlen($text) > self::MAX_PAGE_CHARS) {
            throw new HttpException(422, 'Teks OCR halaman melebihi batas yang diizinkan.');
        }
        $text = trim($text);

        $source = (string) ($payload['source'] ?? 'ocr');
        if (!in_array($source, ['native', 'ocr'], true)) {
            throw new HttpException(422, 'Sumber teks halaman tidak valid.');
        }

        $confidence = $payload['confidence'] ?? null;
        if ($confidence !== null && $confidence !== '') {
            if (!is_numeric($confidence) || (float) $confidence < 0 || (float) $confidence > 100) {
                throw new HttpException(422, 'Nilai keyakinan OCR tidak valid.');
            }
            $confidence = round((float) $confidence, 2);
        } else {
            $confidence = null;
        }

        $failed = !empty($payload['failed']);
        $retry = !empty($payload['retry']);
        $pages = $this->processing->pageRows($documentId);
        $current = null;
        foreach ($pages as $page) {
            if ((int) $page['page_number'] === $pageNumber) {
                $current = $page;
                break;
            }
        }

        if ($current !== null && !$this->pageNeedsWork($current) && !$retry) {
            return $this->progressPayload($documentId, $pageNumber, true);
        }

        $notes = $failed
            ? self::FAILED_NOTE
            : ($source === 'native' ? self::NATIVE_NOTE : self::DONE_NOTE);
        $now = date('Y-m-d H:i:s');
        $pdo = Database::connection();
        $versionId = (int) ($document['current_version_id'] ?? 0);

        if ($current === null) {
            $pdo->prepare(
                'INSERT INTO document_pages (document_id, version_id, page_number, source, text, confidence, quality_notes, char_count, created_at, updated_at)
                 VALUES (:document_id, :version_id, :page_number, :source, :text, :confidence, :quality_notes, :char_count, :created_at, :updated_at)'
            )->execute([
                'document_id' => $documentId,
                'version_id' => $versionId ?: null,
                'page_number' => $pageNumber,
                'source' => $source,
                'text' => $failed ? '' : $text,
                'confidence' => $failed ? null : $confidence,
                'quality_notes' => $notes,
                'char_count' => $failed ? 0 : mb_strlen($text),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $pdo->prepare(
                'UPDATE document_pages
                 SET source = :source, text = :text, confidence = :confidence, quality_notes = :quality_notes, char_count = :char_count, updated_at = :updated_at
                 WHERE document_id = :document_id AND page_number = :page_number'
            )->execute([
                'source' => $source,
                'text' => $failed ? (string) ($current['text'] ?? '') : $text,
                'confidence' => $failed ? ($current['confidence'] ?? null) : $confidence,
                'quality_notes' => $notes,
                'char_count' => $failed ? (int) ($current['char_count'] ?? 0) : mb_strlen($text),
                'updated_at' => $now,
                'document_id' => $documentId,
                'page_number' => $pageNumber,
            ]);
        }

        $this->assertTotalSize($documentId);
        $pending = $this->pendingPages($documentId);
        $total = max(count($this->processing->pageRows($documentId)), $knownPages);
        $done = $total - count($pending);
        $this->touch(
            $documentId,
            $failed
                ? 'OCR halaman ' . $pageNumber . ' gagal. Halaman lain tetap disimpan.'
                : 'OCR halaman ' . $pageNumber . ' selesai. ' . $done . ' dari ' . $total . ' halaman.'
        );

        return $this->progressPayload($documentId, $pageNumber, false);
    }

    /** @return array<string, mixed> */
    public function complete(int $documentId, int $jobId): array
    {
        $document = $this->requireWritable($documentId);
        $this->assertJob($documentId, $jobId);
        if ((string) ($document['processing_status'] ?? '') === 'cancelled') {
            throw new HttpException(409, 'Pemrosesan dibatalkan.');
        }

        $pending = $this->pendingPages($documentId);
        if ($pending !== []) {
            throw new HttpException(409, 'Masih ada halaman yang belum selesai dibaca.');
        }

        $this->processing->finishBrowserOcr($documentId);

        return [
            'completed' => true,
            'status' => (string) (($this->documents->find($documentId)['processing_status'] ?? '')),
            'task' => $this->task($documentId),
        ];
    }

    public function heartbeat(int $documentId, int $jobId): void
    {
        $document = $this->requireWritable($documentId);
        $this->assertJob($documentId, $jobId);
        if ((string) ($document['processing_status'] ?? '') === 'cancelled') {
            throw new HttpException(409, 'Pemrosesan dibatalkan.');
        }
        $this->touch($documentId, (string) ($document['processing_message'] ?? 'OCR peramban sedang berjalan.'));
    }

    public function raster(int $documentId, int $page): string
    {
        $document = $this->requireReadable($documentId);
        $extension = strtolower((string) ($document['extension'] ?? ''));
        if (!in_array($extension, ['tif', 'tiff'], true)) {
            throw new HttpException(415, 'Raster halaman hanya tersedia untuk TIFF.');
        }
        $pageCount = max(1, (int) ($document['page_count'] ?? 1));
        if ($page < 1 || $page > $pageCount) {
            throw new HttpException(422, 'Nomor halaman TIFF tidak valid.');
        }

        return $this->tiff->renderPng($this->documents->originalPath($documentId), $page);
    }

    /** @return list<int> */
    public function pendingPages(int $documentId): array
    {
        $pending = [];
        foreach ($this->processing->pageRows($documentId) as $page) {
            if ($this->pageNeedsWork($page)) {
                $pending[] = (int) $page['page_number'];
            }
        }

        return $pending;
    }

    /** @param array<string, mixed> $page */
    public function pageNeedsWork(array $page): bool
    {
        $notes = (string) ($page['quality_notes'] ?? '');

        return $notes === self::WAITING_NOTE || $notes === self::FAILED_NOTE;
    }

    /** @return array<string, mixed> */
    private function requireReadable(int $documentId): array
    {
        return $this->documents->findOrFail($documentId);
    }

    /** @return array<string, mixed> */
    private function requireWritable(int $documentId): array
    {
        $document = $this->documents->findOrFail($documentId);
        if (!$this->canWrite($document)) {
            throw new HttpException(403, 'Anda tidak berwenang menyimpan hasil OCR dokumen ini.');
        }

        return $document;
    }

    /** @param array<string, mixed> $document */
    private function canWrite(array $document): bool
    {
        return AccessService::canAccessDocument($document, 'documents.update') || Auth::can('ocr.process');
    }

    private function assertJob(int $documentId, int $jobId): void
    {
        $runId = $this->processingRunId($documentId);
        if ($jobId < 1 || $runId < 1 || $jobId !== $runId) {
            throw new HttpException(422, 'Identitas pekerjaan pemrosesan tidak valid.');
        }
    }

    /** @param array<string, mixed> $document */
    private function assertWaiting(array $document): void
    {
        $status = (string) ($document['processing_status'] ?? '');
        if ($status === 'cancelled') {
            throw new HttpException(409, 'Pemrosesan dibatalkan.');
        }
        if (!in_array($status, ['extracting', 'ocr_processing'], true)) {
            throw new HttpException(409, 'Dokumen tidak sedang menunggu OCR peramban.');
        }
    }

    private function processingRunId(int $documentId): int
    {
        $statement = Database::connection()->prepare('SELECT id FROM document_processing WHERE document_id = :id LIMIT 1');
        $statement->execute(['id' => $documentId]);

        return (int) $statement->fetchColumn();
    }

    private function touch(int $documentId, string $message): void
    {
        $now = date('Y-m-d H:i:s');
        Database::connection()->prepare(
            'UPDATE documents SET processing_status = :status, processing_message = :message, ocr_status = :ocr_status, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'status' => 'ocr_processing',
            'message' => mb_substr($message, 0, 255),
            'ocr_status' => 'processing',
            'updated_at' => $now,
            'id' => $documentId,
        ]);
        Database::connection()->prepare(
            'UPDATE document_processing SET status = :status, current_stage = :stage, message = :message, updated_at = :updated_at WHERE document_id = :id'
        )->execute([
            'status' => 'ocr_processing',
            'stage' => 'ocr_processing',
            'message' => mb_substr($message, 0, 255),
            'updated_at' => $now,
            'id' => $documentId,
        ]);
    }

    private function assertTotalSize(int $documentId): void
    {
        $total = 0;
        foreach ($this->processing->pageRows($documentId) as $page) {
            $total += (int) ($page['char_count'] ?? 0);
        }
        if ($total > self::MAX_TOTAL_CHARS) {
            throw new HttpException(422, 'Total teks OCR melebihi batas yang diizinkan.');
        }
    }

    /** @return array<string, mixed> */
    private function progressPayload(int $documentId, int $pageNumber, bool $skipped): array
    {
        $task = $this->task($documentId);

        return [
            'saved' => true,
            'skipped' => $skipped,
            'page_number' => $pageNumber,
            'pages_done' => $task['pages_done'],
            'pages_pending' => $task['pages_pending'],
            'pages_total' => $task['pages_total'],
            'task' => $task,
        ];
    }
}
