<?php

declare(strict_types=1);

namespace App\Services\Document;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Exceptions\HttpException;
use App\Services\Access\AccessService;
use App\Services\Audit\AuditService;
use App\Services\Notification\NotificationService;
use App\Services\Storage\StorageService;
use App\Services\Storage\UploadValidator;

final class DocumentService implements DocumentServiceInterface
{
    public function __construct(
        private readonly StorageService $storage = new StorageService(),
        private readonly UploadValidator $uploads = new UploadValidator(),
        private readonly TextExtractor $extractor = new TextExtractor()
    ) {
    }

    public function find(int $id): ?array
    {
        $statement = Database::connection()->prepare(
            'SELECT d.*, f.name AS folder_name, c.name AS category_name, u.full_name AS owner_name
             FROM documents d
             LEFT JOIN folders f ON f.id = d.folder_id
             LEFT JOIN categories c ON c.id = d.category_id
             LEFT JOIN users u ON u.id = d.owner_id
             WHERE d.id = :id AND d.deleted_at IS NULL
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    public function findOrFail(int $id): array
    {
        $document = $this->find($id);
        if ($document === null) {
            throw new HttpException(404, 'Dokumen tidak ditemukan.');
        }
        AccessService::requireDocument($document, 'documents.read');

        return $document;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function paginate(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min($perPage, 100));
        $where = ['d.deleted_at IS NULL'];
        $params = [];

        $status = (string) ($filters['status'] ?? 'active');
        if ($status === 'not_trash') {
            $where[] = 'd.status <> \'trash\'';
        } elseif ($status !== 'all') {
            $where[] = 'd.status = :status';
            $params['status'] = $status;
        }
        if (array_key_exists('folder_id', $filters) && $filters['folder_id'] !== null && $filters['folder_id'] !== '') {
            if ((int) $filters['folder_id'] === 0) {
                $where[] = 'd.folder_id IS NULL';
            } else {
                $where[] = 'd.folder_id = :folder_id';
                $params['folder_id'] = (int) $filters['folder_id'];
            }
        }
        if (!empty($filters['category_id'])) {
            $where[] = 'd.category_id = :category_id';
            $params['category_id'] = (int) $filters['category_id'];
        }
        if (!empty($filters['owner_id'])) {
            $where[] = 'd.owner_id = :owner_id';
            $params['owner_id'] = (int) $filters['owner_id'];
        }
        if (!empty($filters['mine'])) {
            $where[] = 'd.owner_id = :mine';
            $params['mine'] = Auth::id();
        }
        if (!empty($filters['q'])) {
            $where[] = '(d.title LIKE :q_title OR d.document_number LIKE :q_number OR d.original_filename LIKE :q_file)';
            $like = '%' . $filters['q'] . '%';
            $params['q_title'] = $like;
            $params['q_number'] = $like;
            $params['q_file'] = $like;
        }

        $sqlWhere = implode(' AND ', $where);
        $count = Database::connection()->prepare("SELECT COUNT(*) FROM documents d WHERE {$sqlWhere}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $offset = ($page - 1) * $perPage;

        $statement = Database::connection()->prepare(
            "SELECT d.*, c.name AS category_name, f.name AS folder_name, u.full_name AS owner_name
             FROM documents d
             LEFT JOIN categories c ON c.id = d.category_id
             LEFT JOIN folders f ON f.id = d.folder_id
             LEFT JOIN users u ON u.id = d.owner_id
             WHERE {$sqlWhere}
             ORDER BY d.updated_at DESC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $statement->execute($params);
        $items = [];
        foreach ($statement->fetchAll() as $row) {
            if (AccessService::canAccessDocument($row, 'documents.read')) {
                $items[] = $row;
            }
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    public function findMany(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = Database::connection()->prepare(
            "SELECT d.*, c.name AS category_name, f.name AS folder_name, u.full_name AS owner_name
             FROM documents d
             LEFT JOIN categories c ON c.id = d.category_id
             LEFT JOIN folders f ON f.id = d.folder_id
             LEFT JOIN users u ON u.id = d.owner_id
             WHERE d.deleted_at IS NULL AND d.id IN ({$placeholders})
             ORDER BY d.id ASC"
        );
        $statement->execute($ids);
        $items = [];
        foreach ($statement->fetchAll() as $row) {
            if (AccessService::canAccessDocument($row, 'documents.read')) {
                $items[] = $row;
            }
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    public function attentionList(int $limit = 80): array
    {
        $limit = max(1, min($limit, 200));
        $statement = Database::connection()->query(
            "SELECT d.*, c.name AS category_name, f.name AS folder_name, u.full_name AS owner_name
             FROM documents d
             LEFT JOIN categories c ON c.id = d.category_id
             LEFT JOIN folders f ON f.id = d.folder_id
             LEFT JOIN users u ON u.id = d.owner_id
             WHERE d.deleted_at IS NULL
               AND (d.needs_review = 1 OR d.processing_status IN ('failed','uploaded','validating','extracting','ocr_processing','analyzing','metadata_generated','indexing','cancelled'))
             ORDER BY d.updated_at DESC
             LIMIT {$limit}"
        );
        $items = [];
        foreach ($statement->fetchAll() as $row) {
            if (AccessService::canAccessDocument($row, 'documents.read')) {
                $items[] = $row;
            }
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $file
     * @param array<string, mixed> $input
     */
    public function upload(array $file, array $input, bool $alreadyStored = false): int
    {
        AccessService::requirePermission('documents.upload');
        $meta = $alreadyStored ? $this->validateStored($file) : $this->uploads->validate($file);
        $tmp = (string) $file['tmp_name'];
        $checksum = hash_file('sha256', $tmp) ?: '';
        $uuid = $this->uuid();
        $storedName = $uuid . '.' . $meta['extension'];

        $originalTarget = $this->storage->absolutePath('originals', $storedName);
        if (!is_dir(dirname($originalTarget))) {
            mkdir(dirname($originalTarget), 0750, true);
        }
        if ($alreadyStored) {
            if (!copy($tmp, $originalTarget)) {
                throw new HttpException(500, 'Gagal menyimpan berkas asli.');
            }
        } elseif (!move_uploaded_file($tmp, $originalTarget)) {
            throw new HttpException(500, 'Gagal menyimpan berkas unggahan.');
        }

        $workingCopy = $this->storage->absolutePath('documents', $storedName);
        if (!copy($originalTarget, $workingCopy)) {
            @unlink($originalTarget);
            throw new HttpException(500, 'Gagal menyalin berkas kerja.');
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $number = !empty($input['document_number']) ? (string) $input['document_number'] : $this->nextNumber();
            $pdo->prepare(
                'INSERT INTO documents (uuid, folder_id, category_id, owner_id, department_id, title, document_number, description, document_date, status, visibility, mime_type, extension, original_filename, file_size, checksum_sha256, created_at, updated_at)
                 VALUES (:uuid, :folder_id, :category_id, :owner_id, :department_id, :title, :document_number, :description, :document_date, :status, :visibility, :mime_type, :extension, :original_filename, :file_size, :checksum_sha256, :created_at, :updated_at)'
            )->execute([
                'uuid' => $uuid,
                'folder_id' => !empty($input['folder_id']) ? (int) $input['folder_id'] : null,
                'category_id' => !empty($input['category_id']) ? (int) $input['category_id'] : null,
                'owner_id' => Auth::id(),
                'department_id' => Auth::user()['department_id'] ?? null,
                'title' => !empty($input['title']) ? $input['title'] : pathinfo($meta['original_name'], PATHINFO_FILENAME),
                'document_number' => $number,
                'description' => $input['description'] ?? null,
                'document_date' => !empty($input['document_date']) ? $input['document_date'] : null,
                'status' => 'active',
                'visibility' => $input['visibility'] ?? 'internal',
                'mime_type' => $meta['mime'],
                'extension' => $meta['extension'],
                'original_filename' => $meta['original_name'],
                'file_size' => $meta['size'],
                'checksum_sha256' => $checksum,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $documentId = (int) $pdo->lastInsertId();
            $pdo->prepare(
                'INSERT INTO document_versions (document_id, version_number, label, original_disk_path, original_filename, mime_type, extension, file_size, checksum_sha256, revision_notes, uploaded_by, created_at)
                 VALUES (:document_id, 1, \'v1.0\', :original_disk_path, :original_filename, :mime_type, :extension, :file_size, :checksum_sha256, :revision_notes, :uploaded_by, :created_at)'
            )->execute([
                'document_id' => $documentId,
                'original_disk_path' => $storedName,
                'original_filename' => $meta['original_name'],
                'mime_type' => $meta['mime'],
                'extension' => $meta['extension'],
                'file_size' => $meta['size'],
                'checksum_sha256' => $checksum,
                'revision_notes' => 'Versi awal',
                'uploaded_by' => Auth::id(),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $versionId = (int) $pdo->lastInsertId();
            $pdo->prepare('UPDATE documents SET current_version_id = :version_id WHERE id = :id')
                ->execute(['version_id' => $versionId, 'id' => $documentId]);
            $this->syncTags($documentId, (string) ($input['tags'] ?? ''));
            $this->markUploadManual($documentId, $input);
            $this->reindex($documentId);
            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (is_file($originalTarget)) {
                @unlink($originalTarget);
            }
            if (isset($workingCopy) && is_file($workingCopy)) {
                @unlink($workingCopy);
            }
            throw $exception;
        }

        Database::connection()->prepare(
            'UPDATE documents SET processing_status = \'uploaded\', processing_message = :message, ocr_status = \'queued\', ai_status = \'queued\', needs_review = 0 WHERE id = :id'
        )->execute([
            'message' => 'Dokumen berhasil diunggah.',
            'id' => $documentId,
        ]);
        (new DocumentProcessingService())->enqueue($documentId);
        AuditService::log('documents.upload', 'document', $documentId);
        $this->logAccess($documentId, 'upload');
        NotificationService::send((int) Auth::id(), 'upload', 'Unggah berhasil', (string) ($input['title'] ?? $meta['original_name']), '/documents/' . $documentId . '/processing');

        return $documentId;
    }

    public function updateMeta(int $id, array $input): void
    {
        $document = $this->find($id);
        if ($document === null) {
            throw new HttpException(404, 'Dokumen tidak ditemukan.');
        }
        if (empty($input['skip_manual'])) {
            AccessService::requireDocument($document, 'documents.update');
        }
        Database::connection()->prepare(
            'UPDATE documents SET title = :title, document_number = :document_number, description = :description, document_date = :document_date, folder_id = :folder_id, category_id = :category_id, visibility = :visibility, document_type = :document_type, issuer = :issuer, archive_year = :archive_year, confidentiality = :confidentiality, language = :language, status = :status, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'title' => $input['title'] ?? $document['title'],
            'document_number' => $input['document_number'] ?? $document['document_number'],
            'description' => $input['description'] ?? $document['description'],
            'document_date' => !empty($input['document_date']) ? $input['document_date'] : null,
            'folder_id' => !empty($input['folder_id']) ? $input['folder_id'] : null,
            'category_id' => !empty($input['category_id']) ? $input['category_id'] : null,
            'visibility' => $input['visibility'] ?? $document['visibility'],
            'document_type' => $input['document_type'] ?? $document['document_type'] ?? null,
            'issuer' => $input['issuer'] ?? $document['issuer'] ?? null,
            'archive_year' => !empty($input['archive_year']) ? (int) $input['archive_year'] : ($document['archive_year'] ?? null),
            'confidentiality' => $input['confidentiality'] ?? $document['confidentiality'] ?? null,
            'language' => $input['language'] ?? $document['language'] ?? null,
            'status' => $input['status'] ?? $document['status'],
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $id,
        ]);
        $this->syncTags($id, (string) ($input['tags'] ?? ''));
        if (empty($input['skip_manual'])) {
            (new MetadataService())->saveManual($id, $input);
            AuditService::log('documents.update', 'document', $id);
        }
        $this->reindex($id);
    }

    public function markMetadataSaved(int $id): void
    {
        Database::connection()->prepare(
            'UPDATE documents
             SET processing_message = CASE WHEN processing_status = \'completed\' THEN :message ELSE processing_message END,
                 ai_status = CASE WHEN ai_status = \'done\' THEN \'reviewed\' ELSE ai_status END,
                 updated_at = :updated_at
             WHERE id = :id'
        )->execute([
            'message' => 'Metadata sudah disimpan.',
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $id,
        ]);
    }

    public function move(int $id, ?int $folderId): void
    {
        $document = $this->findOrFail($id);
        AccessService::requireDocument($document, 'documents.update');
        Database::connection()->prepare('UPDATE documents SET folder_id = :folder_id, updated_at = :updated_at WHERE id = :id')
            ->execute(['folder_id' => $folderId, 'updated_at' => date('Y-m-d H:i:s'), 'id' => $id]);
        AuditService::log('documents.move', 'document', $id, ['folder_id' => $folderId]);
    }

    public function copy(int $id): int
    {
        $document = $this->findOrFail($id);
        AccessService::requirePermission('documents.create');
        $version = $this->currentVersion($id);
        $source = $this->storage->absolutePath('originals', (string) $version['original_disk_path']);
        $tmp = storage_path('temporary/' . bin2hex(random_bytes(6)));
        copy($source, $tmp);

        return $this->upload([
            'name' => $document['original_filename'],
            'tmp_name' => $tmp,
            'size' => filesize($tmp) ?: 0,
            'error' => UPLOAD_ERR_OK,
        ], [
            'title' => $document['title'] . ' (Salinan)',
            'document_number' => $this->nextNumber(),
            'description' => $document['description'],
            'document_date' => $document['document_date'],
            'folder_id' => $document['folder_id'],
            'category_id' => $document['category_id'],
            'visibility' => $document['visibility'],
            'tags' => '',
        ], true);
    }

    public function setStatus(int $id, string $status): void
    {
        $document = $this->findOrFail($id);
        if ($status === 'trash' || $status === 'archived') {
            AccessService::requireDocument($document, 'documents.delete');
        } else {
            AccessService::requireDocument($document, 'documents.update');
        }
        if ((int) $document['legal_hold'] === 1 && in_array($status, ['trash'], true)) {
            throw new HttpException(423, 'Dokumen dalam legal hold tidak dapat dipindah ke sampah.');
        }
        $fields = [
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
            'archived_at' => $status === 'archived' ? date('Y-m-d H:i:s') : $document['archived_at'],
            'trashed_at' => $status === 'trash' ? date('Y-m-d H:i:s') : null,
            'id' => $id,
        ];
        Database::connection()->prepare(
            'UPDATE documents SET status = :status, archived_at = :archived_at, trashed_at = :trashed_at, updated_at = :updated_at WHERE id = :id'
        )->execute($fields);
        AuditService::log('documents.status', 'document', $id, ['status' => $status]);
    }

    public function toggleFavorite(int $id): void
    {
        $this->findOrFail($id);
        Database::connection()->prepare('UPDATE documents SET is_favorite = 1 - is_favorite, updated_at = :updated_at WHERE id = :id')
            ->execute(['updated_at' => date('Y-m-d H:i:s'), 'id' => $id]);
    }

    public function currentVersion(int $documentId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT v.* FROM document_versions v
             INNER JOIN documents d ON d.current_version_id = v.id
             WHERE d.id = :id LIMIT 1'
        );
        $statement->execute(['id' => $documentId]);
        $row = $statement->fetch();
        if ($row === false) {
            throw new HttpException(404, 'Versi dokumen tidak ditemukan.');
        }

        return $row;
    }

    public function originalPath(int $documentId): string
    {
        $version = $this->currentVersion($documentId);

        return $this->storage->absolutePath('originals', (string) $version['original_disk_path']);
    }

    public function reindex(int $documentId): void
    {
        $document = $this->find($documentId);
        if ($document === null) {
            return;
        }
        $pages = Database::connection()->prepare('SELECT page_number, text FROM document_pages WHERE document_id = :id ORDER BY page_number ASC');
        $pages->execute(['id' => $documentId]);
        $pageText = [];
        foreach ($pages->fetchAll() as $page) {
            $pageText[] = '[Halaman ' . $page['page_number'] . '] ' . $page['text'];
        }
        $ocr = Database::connection()->prepare(
            'SELECT COALESCE(corrected_text, raw_text) FROM ocr_results WHERE document_id = :id ORDER BY id DESC LIMIT 1'
        );
        $ocr->execute(['id' => $documentId]);
        $ocrText = (string) ($ocr->fetchColumn() ?: '');
        $extracted = $pageText !== [] ? implode("\n", $pageText) : ($ocrText !== '' ? $ocrText : $this->extractor->extract($this->originalPath($documentId), (string) $document['extension']));
        $metaBits = trim(($document['issuer'] ?? '') . ' ' . ($document['document_type'] ?? '') . ' ' . ($document['confidentiality'] ?? ''));
        $body = trim(($document['description'] ?? '') . "\n" . $metaBits . "\n" . $extracted);
        Database::connection()->prepare(
            'INSERT INTO document_search_index (document_id, title, document_number, filename, body, updated_at)
             VALUES (:document_id, :title, :document_number, :filename, :body, :updated_at)
             ON DUPLICATE KEY UPDATE title = VALUES(title), document_number = VALUES(document_number), filename = VALUES(filename), body = VALUES(body), updated_at = VALUES(updated_at)'
        )->execute([
            'document_id' => $documentId,
            'title' => $document['title'],
            'document_number' => $document['document_number'],
            'filename' => $document['original_filename'],
            'body' => $body,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function logAccess(int $documentId, string $action): void
    {
        Database::connection()->prepare(
            'INSERT INTO document_access_logs (document_id, user_id, action, ip_address, created_at)
             VALUES (:document_id, :user_id, :action, :ip_address, :created_at)'
        )->execute([
            'document_id' => $documentId,
            'user_id' => Auth::id(),
            'action' => $action,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function tags(int $documentId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT t.* FROM tags t INNER JOIN document_tags dt ON dt.tag_id = t.id WHERE dt.document_id = :id'
        );
        $statement->execute(['id' => $documentId]);

        return $statement->fetchAll();
    }

    /** @param array<string, mixed> $input */
    private function markUploadManual(int $documentId, array $input): void
    {
        $metadata = new MetadataService();
        foreach (['title', 'document_number', 'description', 'document_date', 'folder_id', 'category_id', 'tags'] as $field) {
            if (!empty($input[$field])) {
                $metadata->put($documentId, $field, $input[$field], 'user', true, null, null, 'user');
            }
        }
    }

    public function replaceTags(int $documentId, string $tags): void
    {
        $this->syncTags($documentId, $tags);
    }

    private function syncTags(int $documentId, string $tags): void
    {
        $pdo = Database::connection();
        $pdo->prepare('DELETE FROM document_tags WHERE document_id = :id')->execute(['id' => $documentId]);
        foreach (array_filter(array_map('trim', explode(',', $tags))) as $name) {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name) ?? $name);
            $pdo->prepare('INSERT INTO tags (name, slug, created_at) VALUES (:name, :slug, :created_at) ON DUPLICATE KEY UPDATE name = VALUES(name)')
                ->execute(['name' => $name, 'slug' => $slug, 'created_at' => date('Y-m-d H:i:s')]);
            $tagId = (int) $pdo->query('SELECT id FROM tags WHERE slug = ' . $pdo->quote($slug))->fetchColumn();
            $pdo->prepare('INSERT IGNORE INTO document_tags (document_id, tag_id) VALUES (:document_id, :tag_id)')
                ->execute(['document_id' => $documentId, 'tag_id' => $tagId]);
        }
    }

    private function nextNumber(): string
    {
        $prefix = 'DOC-' . date('Y') . '-';
        $statement = Database::connection()->prepare(
            'SELECT document_number FROM documents WHERE document_number LIKE :prefix ORDER BY id DESC LIMIT 1'
        );
        $statement->execute(['prefix' => $prefix . '%']);
        $last = (string) ($statement->fetchColumn() ?: '');
        $seq = $last !== '' ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /** @param array<string, mixed> $file */
    private function validateStored(array $file): array
    {
        $tmp = (string) $file['tmp_name'];
        $original = (string) $file['name'];
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: 'application/octet-stream';
        $inspection = (new FormatInspector())->inspect($tmp, $extension, $mime);
        if (($inspection['integrity'] ?? 'ok') !== 'ok') {
            throw new HttpException(422, 'Integritas berkas tidak sesuai dengan ekstensi yang diunggah.');
        }

        return [
            'extension' => $extension,
            'mime' => $mime,
            'size' => (int) ($file['size'] ?? filesize($tmp) ?: 0),
            'original_name' => $original,
        ];
    }

    private function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
