<?php

declare(strict_types=1);

namespace App\Controllers\Documents;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Exceptions\HttpException;
use App\Core\Exceptions\ValidationException;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Access\AccessService;
use App\Services\Category\CategoryService;
use App\Services\Document\DocumentService;
use App\Services\Folder\FolderService;
use App\Services\OCR\OcrPipeline;
use App\Services\AI\DocumentIntelligenceService;

final class DocumentController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('documents.read');
        $view = (string) $request->query('view', 'all');
        $filters = [
            'q' => (string) $request->query('q', ''),
            'folder_id' => $request->query('folder_id'),
            'category_id' => $request->query('category_id'),
            'status' => match ($view) {
                'archived' => 'archived',
                'trash' => 'trash',
                'all' => 'all',
                default => 'active',
            },
            'mine' => $view === 'mine',
        ];
        if ($view === 'recent') {
            $filters['status'] = 'all';
        }
        if ($view === 'favorites') {
            $filters['status'] = 'all';
        }

        $page = (int) $request->query('page', 1);
        $perPage = 20;
        $result = (new DocumentService())->paginate($filters, $page, $perPage);
        if ($view === 'favorites') {
            $result['items'] = array_values(array_filter($result['items'], static fn ($row) => (int) $row['is_favorite'] === 1));
        }

        return $this->view('documents/index', [
            'title' => 'Semua Dokumen',
            'activeNav' => 'documents',
            'breadcrumb' => 'Arsip Pintar > Semua Dokumen',
            'viewMode' => $view,
            'display' => (string) $request->query('display', 'list') === 'grid' ? 'grid' : 'list',
            'documents' => $result['items'],
            'total' => $result['total'],
            'page' => $page,
            'perPage' => $perPage,
            'folders' => (new FolderService())->tree(),
            'folderTree' => (new FolderService())->nested(),
            'categories' => (new CategoryService())->all(),
            'filters' => $filters,
        ]);
    }

    public function processingIndex(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('documents.read');

        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids', ''))));
        $service = new DocumentService();
        $documents = $ids !== [] ? $service->findMany($ids) : $service->attentionList();
        $processing = new \App\Services\Document\DocumentProcessingService();
        foreach ($documents as &$document) {
            $document['ui'] = $processing->uiState((int) $document['id']);
        }
        unset($document);

        return $this->view('documents/processing-index', [
            'title' => 'Pemrosesan',
            'activeNav' => 'processing',
            'breadcrumb' => 'Arsip Pintar > Pemrosesan',
            'documents' => $documents,
            'batch' => $ids !== [],
            'pageScript' => 'processing-index.js',
        ]);
    }

    public function create(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('documents.upload');

        return $this->view('documents/upload', [
            'title' => 'Unggah Dokumen',
            'activeNav' => 'upload',
            'breadcrumb' => 'Arsip Pintar > Unggah Dokumen',
            'maxSizeMb' => (int) config('upload.max_size_mb', 20),
            'folders' => (new FolderService())->tree(),
            'selectedFolderId' => $this->uploadFolderId($request),
            'categories' => (new CategoryService())->all(),
            'pageScript' => 'upload.js',
            'narrow' => true,
        ]);
    }

    public function store(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('documents.upload');
        $files = $request->file('files') ?? $request->file('file');
        $service = new DocumentService();
        $ids = [];
        $errors = [];

        if (is_array($files) && isset($files['name']) && is_array($files['name'])) {
            foreach ($files['name'] as $index => $name) {
                try {
                    $ids[] = $service->upload([
                        'name' => $name,
                        'type' => $files['type'][$index],
                        'tmp_name' => $files['tmp_name'][$index],
                        'error' => $files['error'][$index],
                        'size' => $files['size'][$index],
                    ], $request->all());
                } catch (\Throwable $exception) {
                    Logger::error('Unggah dokumen gagal.', [
                        'file' => (string) $name,
                        'error' => $exception->getMessage(),
                    ]);
                    $errors[] = (string) $name . ': ' . $this->uploadErrorMessage($exception);
                }
            }
        } elseif (is_array($files)) {
            $ids[] = $service->upload($files, $request->all());
        }

        if ($ids === []) {
            $message = $errors === [] ? 'Tidak ada berkas yang diunggah.' : implode(' ', $errors);
            if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                return $this->json(['success' => false, 'message' => $message, 'errors' => $errors], 422);
            }
            Session::flash('error', $message);

            return $this->redirect('/documents/create');
        }

        $redirect = count($ids) === 1
            ? '/documents/' . $ids[0] . '/processing'
            : '/processing?ids=' . implode(',', $ids);
        $flash = count($ids) === 1
            ? 'Dokumen berhasil diunggah. Pemrosesan berjalan otomatis.'
            : count($ids) . ' dokumen berhasil diunggah. Pemrosesan berjalan otomatis.';
        if ($errors !== []) {
            $flash .= ' Sebagian berkas gagal: ' . implode(' ', $errors);
        }
        Session::flash($errors === [] ? 'success' : 'error', $flash);

        if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return $this->json([
                'success' => true,
                'ids' => $ids,
                'errors' => $errors,
                'redirect' => url($redirect),
            ]);
        }

        return $this->redirect($redirect);
    }

    public function processing(Request $request, array $params = []): Response
    {
        $document = (new DocumentService())->findOrFail((int) $params['id']);
        $status = (new \App\Services\Document\DocumentProcessingService())->status((int) $document['id']);

        return $this->view('documents/processing', [
            'title' => 'Pemrosesan Dokumen',
            'activeNav' => 'processing',
            'breadcrumb' => 'Arsip Pintar > Pemrosesan',
            'document' => $document,
            'status' => $status,
            'ui' => $status['ui'] ?? (new \App\Services\Document\DocumentProcessingService())->uiState((int) $document['id']),
            'pageScripts' => [
                'vendor/tesseract/tesseract.min.js',
                'vendor/pdfjs/pdf.min.js',
                'browser-ocr.js',
                'processing.js',
            ],
        ]);
    }

    public function processingStatus(Request $request, array $params = []): Response
    {
        ignore_user_abort(true);
        set_time_limit(180);

        $documentId = (int) $params['id'];
        $processing = new \App\Services\Document\DocumentProcessingService();
        $status = $processing->status($documentId);
        $condition = (string) (($status['ui']['condition'] ?? ''));
        $waitingBrowser = !empty($status['ocr']['needed']);
        if ($waitingBrowser) {
            \App\Services\Queue\QueueKick::dispatch();
        } elseif (in_array($condition, ['waiting', 'processing'], true)) {
            $processing->enqueue($documentId, false);
        } else {
            \App\Services\Queue\QueueKick::dispatch();
        }
        \App\Services\Queue\QueueKick::workPending();

        $payload = $processing->status($documentId);
        $payload['urls'] = [
            'document' => url('/documents/' . $documentId),
            'review' => url('/documents/' . $documentId . '/review'),
            'processing' => url('/documents/' . $documentId . '/processing'),
            'upload' => url('/documents/create'),
        ];

        return $this->json([
            'success' => true,
            'data' => $payload,
        ]);
    }

    public function resumeProcessing(Request $request, array $params = []): Response
    {
        $document = (new DocumentService())->findOrFail((int) $params['id']);
        AccessService::requireDocument($document, 'documents.update');
        $message = (new \App\Services\Document\DocumentProcessingService())->resume((int) $params['id']);
        Session::flash('success', $message);

        return $this->redirect('/documents/' . $params['id'] . '/processing');
    }

    public function cancelProcessing(Request $request, array $params = []): Response
    {
        $document = (new DocumentService())->findOrFail((int) $params['id']);
        AccessService::requireDocument($document, 'documents.update');
        $message = (new \App\Services\Document\DocumentProcessingService())->cancel((int) $params['id']);
        Session::flash(str_contains($message, 'dibatalkan') ? 'success' : 'error', $message);

        return $this->redirect('/documents/' . $params['id'] . '/processing');
    }

    public function review(Request $request, array $params = []): Response
    {
        $service = new DocumentService();
        $document = $service->findOrFail((int) $params['id']);
        if ((int) ($document['needs_review'] ?? 0) !== 1 && ($document['processing_status'] ?? '') === 'completed') {
            return $this->redirect('/documents/' . $document['id']);
        }
        $pdo = \App\Core\Database::connection();
        $ai = $pdo->prepare('SELECT * FROM ai_analysis_results WHERE document_id = :id ORDER BY id DESC LIMIT 1');
        $ai->execute(['id' => $document['id']]);
        $preview = (new \App\Services\Document\DocumentPreviewService())->describe($document);

        return $this->view('documents/review', [
            'title' => 'Tinjau Hasil',
            'activeNav' => 'documents',
            'breadcrumb' => 'Arsip Pintar > Semua Dokumen > Tinjau Hasil',
            'document' => $document,
            'tags' => $service->tags((int) $document['id']),
            'fields' => (new \App\Services\Document\MetadataService())->fields((int) $document['id']),
            'pages' => (new \App\Services\Document\DocumentProcessingService())->pageRows((int) $document['id']),
            'ai' => $ai->fetch() ?: null,
            'preview' => $preview,
            'folders' => (new FolderService())->tree(),
            'categories' => (new CategoryService())->all(),
        ]);
    }

    public function saveReview(Request $request, array $params = []): Response
    {
        $id = (int) $params['id'];
        $service = new DocumentService();
        $service->updateMeta($id, $request->all());
        $saved = $service->findOrFail($id);
        if (isset($request->all()['title']) && (string) $saved['title'] !== (string) $request->input('title')) {
            Session::flash('error', 'Metadata belum tersimpan dengan benar. Periksa kembali isian.');

            return $this->redirect('/documents/' . $id . '/review');
        }
        $service->markMetadataSaved($id);
        Session::flash('success', 'Dokumen berhasil disimpan.');

        return $this->redirect('/documents/' . $id);
    }

    public function reanalyze(Request $request, array $params = []): Response
    {
        $document = (new DocumentService())->findOrFail((int) $params['id']);
        AccessService::requireDocument($document, 'documents.update');
        (new \App\Services\Document\DocumentProcessingService())->enqueue((int) $params['id'], true);
        Session::flash('success', 'Analisis dijalankan ulang. Field yang diubah manual tidak akan ditimpa.');

        return $this->redirect('/documents/' . $params['id'] . '/processing');
    }

    public function show(Request $request, array $params = []): Response
    {
        $service = new DocumentService();
        $document = $service->findOrFail((int) $params['id']);
        $service->logAccess((int) $document['id'], 'view');
        $pdo = \App\Core\Database::connection();
        $ocr = $pdo->prepare('SELECT * FROM ocr_results WHERE document_id = :id ORDER BY id DESC LIMIT 1');
        $ocr->execute(['id' => $document['id']]);
        $ai = $pdo->prepare('SELECT * FROM ai_analysis_results WHERE document_id = :id ORDER BY id DESC LIMIT 1');
        $ai->execute(['id' => $document['id']]);

        return $this->view('documents/show', [
            'title' => $document['title'],
            'activeNav' => 'documents',
            'breadcrumb' => 'Arsip Pintar > Semua Dokumen > Detail',
            'document' => $document,
            'tags' => $service->tags((int) $document['id']),
            'ocr' => $ocr->fetch() ?: null,
            'ai' => $ai->fetch() ?: null,
            'pages' => (new \App\Services\Document\DocumentProcessingService())->pageRows((int) $document['id']),
            'preview' => (new \App\Services\Document\DocumentPreviewService())->describe($document),
            'folders' => (new FolderService())->tree(),
            'categories' => (new CategoryService())->all(),
            'pageNumber' => (int) $request->query('page', 1),
            'canUpdate' => AccessService::canAccessDocument($document, 'documents.update'),
            'editing' => AccessService::canAccessDocument($document, 'documents.update') && (string) $request->query('edit', '') === '1',
            'ui' => (new \App\Services\Document\DocumentProcessingService())->uiState((int) $document['id']),
        ]);
    }

    public function update(Request $request, array $params = []): Response
    {
        $id = (int) $params['id'];
        $service = new DocumentService();
        $service->updateMeta($id, $request->all());
        $service->markMetadataSaved($id);
        Session::flash('success', 'Dokumen berhasil disimpan.');

        return $this->redirect('/documents/' . $id);
    }

    public function download(Request $request, array $params = []): Response
    {
        $service = new DocumentService();
        $document = $service->findOrFail((int) $params['id']);
        AccessService::requireDocument($document, 'documents.download');
        $service->logAccess((int) $document['id'], 'download');
        $path = $service->originalPath((int) $document['id']);
        if (!is_file($path)) {
            throw new \App\Core\Exceptions\HttpException(404, 'Berkas dokumen tidak ditemukan di penyimpanan.');
        }
        $preview = new \App\Services\Document\DocumentPreviewService();
        $info = $preview->describe($document);

        return $preview->stream($path, (string) $info['mime'], (string) $document['original_filename'], $request, 'attachment');
    }

    public function preview(Request $request, array $params = []): Response
    {
        $service = new DocumentService();
        $document = $service->findOrFail((int) $params['id']);
        $service->logAccess((int) $document['id'], 'preview');

        return (new \App\Services\Document\DocumentPreviewService())->respond($document, $request);
    }

    public function action(Request $request, array $params = []): Response
    {
        $service = new DocumentService();
        $id = (int) $params['id'];
        $action = (string) $request->input('action', '');
        match ($action) {
            'archive' => $service->setStatus($id, 'archived'),
            'restore' => $service->setStatus($id, 'active'),
            'trash' => $service->setStatus($id, 'trash'),
            'favorite' => $service->toggleFavorite($id),
            'copy' => $service->copy($id),
            'move' => $service->move($id, $request->input('folder_id') ? (int) $request->input('folder_id') : null),
            'ocr' => (new OcrPipeline())->process($id, ['language' => $request->input('language', config('ocr.language'))]),
            'ai' => (new DocumentIntelligenceService())->analyze($id),
            default => null,
        };
        $done = match ($action) {
            'trash' => 'Dokumen dipindah ke sampah.',
            'restore' => 'Dokumen dipulihkan.',
            'archive' => 'Dokumen diarsipkan.',
            'favorite' => 'Status favorit diperbarui.',
            'copy' => 'Salinan dokumen dibuat.',
            'ocr' => 'Pemindaian dijalankan ulang.',
            'ai' => 'Analisis AI dijalankan ulang.',
            default => 'Tindakan dokumen selesai.',
        };
        Session::flash('success', $done);

        return $this->redirect('/documents/' . $id);
    }

    public function bulk(Request $request, array $params = []): Response
    {
        $ids = $request->input('ids', []);
        $action = (string) $request->input('action', '');
        $service = new DocumentService();
        if (is_array($ids)) {
            foreach ($ids as $id) {
                match ($action) {
                    'trash' => $service->setStatus((int) $id, 'trash'),
                    'archive' => $service->setStatus((int) $id, 'archived'),
                    'move' => $service->move((int) $id, $request->input('folder_id') ? (int) $request->input('folder_id') : null),
                    default => null,
                };
            }
        }
        Session::flash('success', 'Aksi massal selesai.');

        return $this->redirect('/documents');
    }

    private function uploadFolderId(Request $request): int
    {
        $raw = $request->query('folder_id');
        if ($raw !== null && $raw !== '') {
            return max(0, (int) $raw);
        }
        foreach ((new FolderService())->tree() as $folder) {
            if (($folder['path'] ?? '') === '/') {
                return (int) $folder['id'];
            }
        }

        return 0;
    }

    private function uploadErrorMessage(\Throwable $exception): string
    {
        if ($exception instanceof HttpException || $exception instanceof ValidationException) {
            return $exception->getMessage();
        }

        return 'Berkas tidak dapat diproses.';
    }
}
