<?php

declare(strict_types=1);

namespace App\Services\Version;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Exceptions\HttpException;
use App\Services\Access\AccessService;
use App\Services\Audit\AuditService;
use App\Services\Document\DocumentService;
use App\Services\Storage\StorageService;
use App\Services\Storage\UploadValidator;

final class VersionService implements VersionServiceInterface
{
    public function history(int $documentId): array
    {
        $document = (new DocumentService())->findOrFail($documentId);
        $statement = Database::connection()->prepare(
            'SELECT v.*, u.full_name AS uploader_name
             FROM document_versions v
             LEFT JOIN users u ON u.id = v.uploaded_by
             WHERE v.document_id = :id
             ORDER BY v.version_number DESC'
        );
        $statement->execute(['id' => $documentId]);

        return ['document' => $document, 'versions' => $statement->fetchAll()];
    }

    public function upload(int $documentId, array $file, string $notes): int
    {
        $documents = new DocumentService();
        $document = $documents->findOrFail($documentId);
        AccessService::requireDocument($document, 'documents.update');
        $meta = (new UploadValidator())->validate($file);
        $uuid = bin2hex(random_bytes(8));
        $stored = $uuid . '.' . $meta['extension'];
        $storage = new StorageService();
        $target = $storage->absolutePath('originals', $stored);
        if (!move_uploaded_file((string) $file['tmp_name'], $target)) {
            throw new HttpException(500, 'Gagal menyimpan versi baru.');
        }

        $pdo = Database::connection();
        $next = (int) $pdo->query('SELECT COALESCE(MAX(version_number), 0) + 1 FROM document_versions WHERE document_id = ' . (int) $documentId)->fetchColumn();
        $pdo->prepare(
            'INSERT INTO document_versions (document_id, version_number, label, original_disk_path, original_filename, mime_type, extension, file_size, checksum_sha256, revision_notes, uploaded_by, created_at)
             VALUES (:document_id, :version_number, :label, :original_disk_path, :original_filename, :mime_type, :extension, :file_size, :checksum_sha256, :revision_notes, :uploaded_by, :created_at)'
        )->execute([
            'document_id' => $documentId,
            'version_number' => $next,
            'label' => 'v' . $next . '.0',
            'original_disk_path' => $stored,
            'original_filename' => $meta['original_name'],
            'mime_type' => $meta['mime'],
            'extension' => $meta['extension'],
            'file_size' => $meta['size'],
            'checksum_sha256' => hash_file('sha256', $target) ?: '',
            'revision_notes' => $notes,
            'uploaded_by' => Auth::id(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $versionId = (int) $pdo->lastInsertId();
        $pdo->prepare(
            'UPDATE documents SET current_version_id = :version_id, mime_type = :mime_type, extension = :extension, original_filename = :original_filename, file_size = :file_size, checksum_sha256 = :checksum, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'version_id' => $versionId,
            'mime_type' => $meta['mime'],
            'extension' => $meta['extension'],
            'original_filename' => $meta['original_name'],
            'file_size' => $meta['size'],
            'checksum' => hash_file('sha256', $target) ?: '',
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $documentId,
        ]);
        AuditService::log('versions.upload', 'document', $documentId, ['version' => $next]);

        return $versionId;
    }

    public function restore(int $documentId, int $versionId): void
    {
        $documents = new DocumentService();
        $document = $documents->findOrFail($documentId);
        AccessService::requireDocument($document, 'documents.update');
        $statement = Database::connection()->prepare('SELECT * FROM document_versions WHERE id = :id AND document_id = :document_id');
        $statement->execute(['id' => $versionId, 'document_id' => $documentId]);
        $version = $statement->fetch();
        if ($version === false) {
            throw new HttpException(404, 'Versi tidak ditemukan.');
        }
        Database::connection()->prepare(
            'UPDATE documents SET current_version_id = :version_id, mime_type = :mime_type, extension = :extension, original_filename = :original_filename, file_size = :file_size, checksum_sha256 = :checksum, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'version_id' => $versionId,
            'mime_type' => $version['mime_type'],
            'extension' => $version['extension'],
            'original_filename' => $version['original_filename'],
            'file_size' => $version['file_size'],
            'checksum' => $version['checksum_sha256'],
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $documentId,
        ]);
        AuditService::log('versions.restore', 'document', $documentId, ['version_id' => $versionId]);
    }
}
