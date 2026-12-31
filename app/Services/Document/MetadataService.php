<?php

declare(strict_types=1);

namespace App\Services\Document;

use App\Core\Database;

final class MetadataService
{
    /** @var list<string> */
    public const FIELDS = [
        'title',
        'document_type',
        'category_id',
        'document_number',
        'document_date',
        'issuer',
        'archive_year',
        'description',
        'tags',
        'folder_id',
        'status',
        'confidentiality',
        'language',
        'summary',
    ];

    /** @return array<string, array<string, mixed>> */
    public function fields(int $documentId): array
    {
        $statement = Database::connection()->prepare('SELECT * FROM document_metadata WHERE document_id = :id');
        $statement->execute(['id' => $documentId]);
        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $rows[(string) $row['meta_key']] = $row;
        }

        return $rows;
    }

    public function unlock(int $documentId, string $key): void
    {
        Database::connection()->prepare(
            'UPDATE document_metadata SET is_manual = 0, updated_at = :updated_at WHERE document_id = :document_id AND meta_key = :meta_key'
        )->execute([
            'updated_at' => date('Y-m-d H:i:s'),
            'document_id' => $documentId,
            'meta_key' => $key,
        ]);
    }

    public function isManual(int $documentId, string $key): bool
    {
        $fields = $this->fields($documentId);

        return isset($fields[$key]) && (int) $fields[$key]['is_manual'] === 1;
    }

    /** @return list<string> */
    public function manualKeys(int $documentId): array
    {
        $keys = [];
        foreach ($this->fields($documentId) as $key => $row) {
            if ((int) $row['is_manual'] === 1) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    public function put(
        int $documentId,
        string $key,
        mixed $value,
        string $source = 'user',
        bool $manual = false,
        ?float $confidence = null,
        ?int $page = null,
        string $origin = 'user'
    ): void {
        if ($this->isManual($documentId, $key) && !$manual && $source !== 'user') {
            return;
        }

        Database::connection()->prepare(
            'INSERT INTO document_metadata (document_id, meta_key, meta_value, source, verified, confidence, source_page, origin, is_manual, created_at, updated_at)
             VALUES (:document_id, :meta_key, :meta_value, :source, :verified, :confidence, :source_page, :origin, :is_manual, :created_at, :updated_at)
             ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value), source = VALUES(source), verified = VALUES(verified), confidence = VALUES(confidence), source_page = VALUES(source_page), origin = VALUES(origin), is_manual = VALUES(is_manual), updated_at = VALUES(updated_at)'
        )->execute([
            'document_id' => $documentId,
            'meta_key' => $key,
            'meta_value' => $value === null ? null : (string) $value,
            'source' => $source,
            'verified' => $manual ? 1 : 0,
            'confidence' => $confidence,
            'source_page' => $page,
            'origin' => $origin,
            'is_manual' => $manual ? 1 : 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @param array<string, mixed> $input */
    public function saveManual(int $documentId, array $input): void
    {
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $this->put($documentId, $field, $input[$field], 'user', true, null, null, 'user');
        }
        Database::connection()->prepare('UPDATE documents SET metadata_manual_json = :json, needs_review = 0, updated_at = :updated_at WHERE id = :id')
            ->execute([
                'json' => json_encode($this->manualKeys($documentId), JSON_UNESCAPED_UNICODE),
                'updated_at' => date('Y-m-d H:i:s'),
                'id' => $documentId,
            ]);
    }
}
