<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Core\Database;
use App\Services\AI\GeminiClient;

final class EmbeddingService
{
    public function __construct(private readonly GeminiClient $client = new GeminiClient())
    {
    }

    public function index(int $documentId): void
    {
        $statement = Database::connection()->prepare('SELECT body FROM document_search_index WHERE document_id = :id');
        $statement->execute(['id' => $documentId]);
        $body = trim((string) ($statement->fetchColumn() ?: ''));
        if ($body === '') {
            return;
        }

        $chunks = $this->chunkByPages($documentId, $body);
        Database::connection()->prepare('DELETE FROM document_embeddings WHERE document_id = :id')->execute(['id' => $documentId]);
        foreach ($chunks as $index => $chunk) {
            $vector = $this->client->embed($chunk);
            if ($vector === []) {
                continue;
            }
            Database::connection()->prepare(
                'INSERT INTO document_embeddings (document_id, chunk_index, model, content, embedding_json, created_at)
                 VALUES (:document_id, :chunk_index, :model, :content, :embedding_json, :created_at)'
            )->execute([
                'document_id' => $documentId,
                'chunk_index' => $index,
                'model' => (string) config('gemini.embedding_model', 'gemini-embedding-001'),
                'content' => $chunk,
                'embedding_json' => json_encode($vector),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /** @return list<float> */
    public function embedQuery(string $query): array
    {
        return $this->client->embed($query);
    }

    /** @return list<string> */
    private function chunkByPages(int $documentId, string $fallback): array
    {
        $statement = Database::connection()->prepare(
            'SELECT page_number, text FROM document_pages WHERE document_id = :id ORDER BY page_number ASC'
        );
        $statement->execute(['id' => $documentId]);
        $parts = [];
        foreach ($statement->fetchAll() as $page) {
            $text = trim((string) $page['text']);
            if ($text === '') {
                continue;
            }
            $prefix = 'Halaman ' . (int) $page['page_number'] . '. ';
            $length = mb_strlen($text);
            for ($i = 0; $i < $length; $i += 1100) {
                $parts[] = $prefix . mb_substr($text, $i, 1100);
                if (count($parts) >= 32) {
                    return $parts;
                }
            }
        }

        return $parts === [] ? $this->chunk($fallback) : $parts;
    }

    /** @return list<string> */
    private function chunk(string $text): array
    {
        $text = trim($text);
        $parts = [];
        $length = mb_strlen($text);
        for ($i = 0; $i < $length; $i += 1200) {
            $parts[] = mb_substr($text, $i, 1200);
            if (count($parts) >= 32) {
                break;
            }
        }

        return $parts === [] ? [$text] : $parts;
    }
}
