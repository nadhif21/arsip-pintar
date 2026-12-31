<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Core\Auth;
use App\Core\Database;
use App\Services\Access\AccessService;
use App\Services\Document\DocumentService;

final class SearchService implements SearchServiceInterface
{
    public function search(string $query, array $filters = []): array
    {
        $query = trim($query);
        $pdo = Database::connection();
        $params = [];
        $sql = 'SELECT d.*, i.body, c.name AS category_name, f.name AS folder_name
                FROM documents d
                LEFT JOIN document_search_index i ON i.document_id = d.id
                LEFT JOIN categories c ON c.id = d.category_id
                LEFT JOIN folders f ON f.id = d.folder_id
                WHERE d.deleted_at IS NULL AND d.status <> \'trash\'';

        if ($query !== '') {
            $sql .= ' AND (MATCH(i.title, i.document_number, i.filename, i.body) AGAINST (:q IN BOOLEAN MODE)
                      OR d.title LIKE :like_title OR d.document_number LIKE :like_number OR d.original_filename LIKE :like_file OR i.body LIKE :like_body)';
            $params['q'] = $query . '*';
            $like = '%' . $query . '%';
            $params['like_title'] = $like;
            $params['like_number'] = $like;
            $params['like_file'] = $like;
            $params['like_body'] = $like;
        }
        if (!empty($filters['category_id'])) {
            $sql .= ' AND d.category_id = :category_id';
            $params['category_id'] = (int) $filters['category_id'];
        }
        if (!empty($filters['folder_id'])) {
            $sql .= ' AND d.folder_id = :folder_id';
            $params['folder_id'] = (int) $filters['folder_id'];
        }
        if (!empty($filters['owner_id'])) {
            $sql .= ' AND d.owner_id = :owner_id';
            $params['owner_id'] = (int) $filters['owner_id'];
        }
        if (!empty($filters['date_from'])) {
            $sql .= ' AND d.document_date >= :date_from';
            $params['date_from'] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $sql .= ' AND d.document_date <= :date_to';
            $params['date_to'] = $filters['date_to'];
        }
        if (!empty($filters['document_type'])) {
            $sql .= ' AND d.document_type = :document_type';
            $params['document_type'] = $filters['document_type'];
        }
        if (!empty($filters['archive_year'])) {
            $sql .= ' AND d.archive_year = :archive_year';
            $params['archive_year'] = (int) $filters['archive_year'];
        }
        if (!empty($filters['status'])) {
            $sql .= ' AND d.status = :doc_status';
            $params['doc_status'] = $filters['status'];
        }
        if (!empty($filters['confidentiality'])) {
            $sql .= ' AND d.confidentiality = :confidentiality';
            $params['confidentiality'] = $filters['confidentiality'];
        }
        if (!empty($filters['issuer'])) {
            $sql .= ' AND d.issuer LIKE :issuer';
            $params['issuer'] = '%' . $filters['issuer'] . '%';
        }
        if (!empty($filters['tag'])) {
            $sql .= ' AND EXISTS (
                SELECT 1 FROM document_tags dt
                INNER JOIN tags t ON t.id = dt.tag_id
                WHERE dt.document_id = d.id AND (t.name LIKE :tag OR t.slug LIKE :tag_slug)
            )';
            $params['tag'] = '%' . $filters['tag'] . '%';
            $params['tag_slug'] = '%' . $filters['tag'] . '%';
        }

        $sort = (string) ($filters['sort'] ?? 'updated');
        $sql .= match ($sort) {
            'title' => ' ORDER BY d.title ASC',
            'date' => ' ORDER BY d.document_date DESC',
            default => ' ORDER BY d.updated_at DESC',
        };
        $sql .= ' LIMIT 100';

        try {
            $statement = $pdo->prepare($sql);
            $statement->execute($params);
            $rows = $statement->fetchAll();
        } catch (\Throwable) {
            $fallback = $pdo->prepare(
                'SELECT d.*, i.body FROM documents d
                 LEFT JOIN document_search_index i ON i.document_id = d.id
                 WHERE d.deleted_at IS NULL AND d.status <> \'trash\'
                   AND (d.title LIKE :like_title OR i.body LIKE :like_body)
                 ORDER BY d.updated_at DESC LIMIT 100'
            );
            $like = '%' . $query . '%';
            $fallback->execute(['like_title' => $like, 'like_body' => $like]);
            $rows = $fallback->fetchAll();
        }

        $results = [];
        foreach ($rows as $row) {
            if (AccessService::canAccessDocument($row, 'documents.read')) {
                $results[] = $this->withSnippet($row, $query);
            }
        }

        if ($query !== '' && Auth::id() !== null) {
            $pdo->prepare('INSERT INTO search_histories (user_id, query, filters_json, created_at) VALUES (:user_id, :query, :filters_json, :created_at)')
                ->execute([
                    'user_id' => Auth::id(),
                    'query' => mb_substr($query, 0, 255),
                    'filters_json' => json_encode($filters, JSON_UNESCAPED_UNICODE),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
        }

        return $results;
    }

    /** @return list<array<string, mixed>> */
    public function searchByPages(string $query): array
    {
        $like = '%' . $query . '%';
        $statement = Database::connection()->prepare(
            'SELECT d.*, p.page_number, p.text AS body
             FROM document_pages p
             INNER JOIN documents d ON d.id = p.document_id
             WHERE d.deleted_at IS NULL AND d.status <> \'trash\' AND p.text LIKE :like
             ORDER BY d.updated_at DESC LIMIT 50'
        );
        $statement->execute(['like' => $like]);
        $results = [];
        foreach ($statement->fetchAll() as $row) {
            if (AccessService::canAccessDocument($row, 'documents.read')) {
                $row['snippet'] = mb_substr((string) $row['body'], 0, 220);
                $results[] = $row;
            }
        }

        return $results;
    }

    /** @param array<string, mixed> $row */
    private function withSnippet(array $row, string $query): array
    {
        $pages = Database::connection()->prepare('SELECT page_number, text FROM document_pages WHERE document_id = :id ORDER BY page_number ASC');
        $pages->execute(['id' => $row['id']]);
        foreach ($pages->fetchAll() as $page) {
            $text = (string) $page['text'];
            if ($query !== '' && mb_stripos($text, $query) !== false) {
                $pos = mb_stripos($text, $query);
                $start = max(0, (int) $pos - 70);
                $row['page_number'] = (int) $page['page_number'];
                $row['snippet'] = mb_substr($text, $start, 220);
                return $row;
            }
        }
        $row['snippet'] = mb_substr((string) ($row['body'] ?? $row['description'] ?? ''), 0, 220);
        $row['page_number'] = $row['page_number'] ?? null;

        return $row;
    }

    public function semantic(string $query, int $limit = 10): array
    {
        $embedding = (new EmbeddingService())->embedQuery($query);
        if ($embedding === []) {
            return $this->search($query);
        }

        $rows = Database::connection()->query(
            'SELECT e.*, d.* FROM document_embeddings e INNER JOIN documents d ON d.id = e.document_id WHERE d.deleted_at IS NULL AND d.status <> \'trash\''
        )->fetchAll();

        $scored = [];
        foreach ($rows as $row) {
            if (!AccessService::canAccessDocument($row, 'documents.read')) {
                continue;
            }
            $vector = json_decode((string) $row['embedding_json'], true);
            if (!is_array($vector)) {
                continue;
            }
            $row['score'] = $this->cosine($embedding, $vector);
            $scored[] = $row;
        }
        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, $limit);
    }

    /** @param list<float> $a @param list<float> $b */
    private function cosine(array $a, array $b): float
    {
        $dot = 0.0;
        $na = 0.0;
        $nb = 0.0;
        $len = min(count($a), count($b));
        for ($i = 0; $i < $len; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] ** 2;
            $nb += $b[$i] ** 2;
        }
        if ($na == 0.0 || $nb == 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($na) * sqrt($nb));
    }
}
