<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Jobs\ProcessEmbeddingJob;
use App\Services\Access\AccessService;
use App\Services\Document\TextExtractor;
use App\Services\Queue\QueueService;
use App\Services\Search\EmbeddingService;
use App\Services\Storage\StorageService;

final class ChatRetrievalService
{
    private const MIN_KEYWORD_SCORE = 3.4;
    private const MIN_SEMANTIC_SCORE = 0.42;

    public function __construct(
        private readonly ChatQueryService $query = new ChatQueryService(),
        private readonly ChatContextService $context = new ChatContextService(),
        private readonly DocumentIntelligenceService $intel = new DocumentIntelligenceService(),
        private readonly EmbeddingService $embeddings = new EmbeddingService(),
        private readonly QueueService $queue = new QueueService(),
        private readonly TextExtractor $extractor = new TextExtractor(),
        private readonly StorageService $storage = new StorageService()
    ) {
    }

    /**
     * @param array<string, mixed> $scope
     * @param array<string, mixed> $intent
     * @return array{sources: list<array<string, mixed>>, cache_hit: bool, documents: int, pages: int, compare_ready: bool, notes: list<string>}
     */
    public function retrieve(string $query, array $scope, array $intent, int $userId): array
    {
        $query = trim($query);
        if ($query === '') {
            return $this->emptyResult();
        }

        $expanded = trim($query . ' ' . implode(' ', $this->query->expandSynonyms($query)));
        $cacheKey = $this->cacheKey($expanded, $scope, $intent, $userId);
        $cached = $this->readCache($cacheKey, $userId);
        if ($cached !== null) {
            return $cached + ['cache_hit' => true];
        }

        $this->queueMissingEmbeddings($scope);
        $candidates = [];
        foreach ($this->keywordPages($expanded, $scope) as $row) {
            $this->pushCandidate($candidates, $row, $expanded, (float) ($row['keyword_score'] ?? 0));
        }

        foreach ($this->titlePages($expanded, $scope) as $row) {
            $this->pushCandidate($candidates, $row, $expanded, (float) ($row['keyword_score'] ?? 0) + 3.0);
        }

        $strongKeyword = 0;
        $versionEvidence = false;
        foreach ($candidates as $candidate) {
            if ($this->isRelevant($candidate, $expanded, $intent, $scope) && (float) $candidate['score'] >= 8.0) {
                $strongKeyword++;
            }
            if (!empty($intent['compare_versions']) && $this->isRelevant($candidate, $expanded, $intent, $scope)) {
                $versionEvidence = true;
            }
        }
        $skipSemantic = !empty($intent['compare_versions']) && !$versionEvidence;
        if ($strongKeyword < 2 && !$skipSemantic) {
            foreach ($this->semanticPages($expanded, $scope) as $row) {
                $this->pushCandidate($candidates, $row, $expanded, (float) ($row['semantic_score'] ?? 0) * 6);
            }
        }

        if (($intent['intent'] ?? '') === 'summarize' && ($scope['document_ids'] ?? []) !== []) {
            foreach ($this->leadingPages($scope['document_ids'], 6) as $row) {
                $this->pushCandidate($candidates, $row, $expanded, 2.4);
            }
        }

        $requestedPage = isset($intent['requested_page']) ? (int) $intent['requested_page'] : 0;
        $pageScopeIds = $scope['document_ids'] ?? [];
        if (!is_array($pageScopeIds) || $pageScopeIds === []) {
            $pageScopeIds = $this->mentionedDocumentIds($expanded, $scope);
        }
        if ($pageScopeIds !== [] && $requestedPage > 0) {
            foreach ($this->pagesByNumber($pageScopeIds, $requestedPage) as $row) {
                $this->pushCandidate($candidates, $row, $expanded, 8.0);
            }
        }
        if ($pageScopeIds !== [] && !empty($intent['last_page'])) {
            foreach ($this->lastPages($pageScopeIds) as $row) {
                $this->pushCandidate($candidates, $row, $expanded, 8.0);
            }
        }

        $notes = [];
        if (!empty($intent['compare_versions'])) {
            foreach ($this->previousVersionPages($expanded, $scope) as $row) {
                $this->pushCandidate($candidates, $row, $expanded, 7.5);
            }
            $versionNote = $this->versionAvailabilityNote($scope, $expanded);
            if ($versionNote !== '') {
                $notes[] = $versionNote;
            }
        }

        $ranked = array_values($candidates);
        usort($ranked, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
        $relevant = [];
        foreach ($ranked as $row) {
            if ($this->isRelevant($row, $expanded, $intent, $scope)) {
                $relevant[] = $row;
            }
        }
        if (($intent['intent'] ?? '') === 'compare') {
            $mentioned = $scope['document_ids'] ?? [];
            if (!is_array($mentioned) || $mentioned === []) {
                $mentioned = $this->mentionedDocumentIds($expanded, $scope);
            }
            if (count($mentioned) >= 2) {
                $scope['document_ids'] = $mentioned;
                $relevant = array_values(array_filter(
                    $relevant,
                    static fn (array $row): bool => in_array((int) $row['document_id'], array_map('intval', $mentioned), true)
                ));
            }
        }
        $limited = $this->limitResults($relevant, $intent, $scope);
        $limited = $this->ensureCompareCoverage($limited, $relevant, $intent, $scope, $expanded);

        $sources = [];
        foreach ($limited as $row) {
            $document = $this->authorizedRow($row);
            if ($document === null) {
                continue;
            }
            $pageNumber = isset($row['page_number']) ? (int) $row['page_number'] : null;
            $sources[] = [
                'document_id' => (int) $document['id'],
                'title' => (string) $document['title'],
                'document_number' => (string) ($document['document_number'] ?? ''),
                'page_number' => $pageNumber,
                'excerpt' => (string) $row['excerpt'],
                'score' => round((float) $row['score'], 4),
                'quality' => (string) ($row['quality'] ?? ''),
                'version_label' => (string) ($row['version_label'] ?? ''),
                'url' => url('/documents/' . $document['id'] . ($pageNumber ? '?page=' . $pageNumber : '')),
            ];
        }

        $documentCount = count(array_unique(array_column($sources, 'document_id')));
        if (!empty($intent['compare_versions']) && $sources === [] && $notes === []) {
            $notes[] = 'Arsip tidak memuat versi lama dan baru untuk topik yang ditanyakan.';
        }
        $payload = [
            'sources' => $sources,
            'documents' => $documentCount,
            'pages' => count($sources),
            'compare_ready' => $this->compareReady($intent, $sources, $documentCount),
            'notes' => $notes,
        ];
        $this->writeCache($cacheKey, $userId, $payload);

        return $payload + ['cache_hit' => false];
    }

    /**
     * @param array<string, mixed> $scope
     * @return list<array<string, mixed>>
     */
    private function keywordPages(string $query, array $scope): array
    {
        $tokens = $this->query->tokens($query);
        $identifiers = $this->query->identifiers($query);
        $rows = [];

        $boolean = $this->booleanQuery($tokens, $identifiers);
        if ($boolean !== '') {
            $rows = array_merge($rows, $this->fulltextPages($boolean, $scope));
        }

        foreach (array_slice(array_merge($identifiers, $tokens), 0, 8) as $token) {
            if ($this->isGenericToken($token)) {
                continue;
            }
            $rows = array_merge($rows, $this->likePages($token, $scope));
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $scope
     * @return list<array<string, mixed>>
     */
    private function titlePages(string $query, array $scope): array
    {
        [$filterSql, $params] = $this->scopeSql($scope);
        $sql = 'SELECT d.* FROM documents d
                WHERE d.deleted_at IS NULL AND d.status <> \'trash\'' . $filterSql . '
                ORDER BY d.updated_at DESC
                LIMIT 80';
        $statement = Database::connection()->prepare($sql);
        $statement->execute($params);
        $tokens = $this->query->tokens($query);
        $matchedIds = [];
        foreach ($statement->fetchAll() as $document) {
            if ($this->authorizedRow($document) === null) {
                continue;
            }
            $title = mb_strtolower((string) ($document['title'] ?? ''));
            $number = mb_strtolower((string) ($document['document_number'] ?? ''));
            $hit = false;
            foreach ($tokens as $token) {
                if (mb_strlen($token) < 3 || $this->isGenericToken($token)) {
                    continue;
                }
                if (str_contains($title, $token) || str_contains($number, $token) || $this->fuzzyContains($title, $token)) {
                    $hit = true;
                    break;
                }
            }
            if ($hit || $this->fuzzyTitle($title, $query)) {
                $matchedIds[] = (int) $document['id'];
            }
            if (count($matchedIds) >= 6) {
                break;
            }
        }
        if ($matchedIds === []) {
            return [];
        }

        $pages = $this->leadingPages($matchedIds, 8);
        if ($pages !== []) {
            return $pages;
        }

        $fallback = [];
        foreach ($matchedIds as $documentId) {
            $document = $this->context->authorizedDocument($documentId);
            if ($document === null) {
                continue;
            }
            $document['page_number'] = 1;
            $document['text'] = 'Teks halaman belum tersedia atau hasil pindaian kosong.';
            $document['char_count'] = 0;
            $document['quality_notes'] = 'Teks kosong atau kualitas rendah.';
            $document['keyword_score'] = 4.0;
            $fallback[] = $document;
        }

        return $fallback;
    }

    /**
     * @param array<string, mixed> $scope
     * @return list<array<string, mixed>>
     */
    private function fulltextPages(string $boolean, array $scope): array
    {
        [$filterSql, $params] = $this->scopeSql($scope);
        $sql = 'SELECT d.*, p.page_number, p.text, p.char_count, p.quality_notes, p.source,
                       MATCH(p.text) AGAINST (:boolean IN BOOLEAN MODE) AS keyword_score
                FROM document_pages p
                INNER JOIN documents d ON d.id = p.document_id
                WHERE d.deleted_at IS NULL AND d.status <> \'trash\'
                  AND MATCH(p.text) AGAINST (:boolean_match IN BOOLEAN MODE)' . $filterSql . '
                ORDER BY keyword_score DESC
                LIMIT 24';
        $params['boolean'] = $boolean;
        $params['boolean_match'] = $boolean;

        try {
            $statement = Database::connection()->prepare($sql);
            $statement->execute($params);

            return $statement->fetchAll();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param array<string, mixed> $scope
     * @return list<array<string, mixed>>
     */
    private function likePages(string $token, array $scope): array
    {
        [$filterSql, $params] = $this->scopeSql($scope);
        $sql = 'SELECT d.*, p.page_number, p.text, p.char_count, p.quality_notes, p.source, 1.5 AS keyword_score
                FROM document_pages p
                INNER JOIN documents d ON d.id = p.document_id
                WHERE d.deleted_at IS NULL AND d.status <> \'trash\'
                  AND (p.text LIKE :like_text OR d.title LIKE :like_title OR d.document_number LIKE :like_number)' . $filterSql . '
                ORDER BY d.updated_at DESC
                LIMIT 16';
        $like = '%' . $token . '%';
        $params['like_text'] = $like;
        $params['like_title'] = $like;
        $params['like_number'] = $like;
        $statement = Database::connection()->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    /**
     * @param list<int> $documentIds
     * @return list<array<string, mixed>>
     */
    private function leadingPages(array $documentIds, int $limit = 8): array
    {
        if ($documentIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($documentIds), '?'));
        $statement = Database::connection()->prepare(
            "SELECT d.*, p.page_number, p.text, p.char_count, p.quality_notes, p.source, 0.8 AS keyword_score
             FROM document_pages p
             INNER JOIN documents d ON d.id = p.document_id
             WHERE p.document_id IN ({$placeholders})
             ORDER BY p.document_id ASC, p.page_number ASC
             LIMIT {$limit}"
        );
        $statement->execute($documentIds);

        return $statement->fetchAll();
    }

    /**
     * @param list<int> $documentIds
     * @return list<array<string, mixed>>
     */
    private function pagesByNumber(array $documentIds, int $pageNumber): array
    {
        if ($documentIds === [] || $pageNumber < 1) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($documentIds), '?'));
        $statement = Database::connection()->prepare(
            "SELECT d.*, p.page_number, p.text, p.char_count, p.quality_notes, p.source, 8.0 AS keyword_score
             FROM document_pages p
             INNER JOIN documents d ON d.id = p.document_id
             WHERE p.document_id IN ({$placeholders}) AND p.page_number = ?
             ORDER BY p.document_id ASC"
        );
        $statement->execute([...$documentIds, $pageNumber]);

        return $statement->fetchAll();
    }

    /**
     * @param list<int> $documentIds
     * @return list<array<string, mixed>>
     */
    private function lastPages(array $documentIds): array
    {
        if ($documentIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($documentIds), '?'));
        $statement = Database::connection()->prepare(
            "SELECT d.*, p.page_number, p.text, p.char_count, p.quality_notes, p.source, 8.0 AS keyword_score
             FROM document_pages p
             INNER JOIN documents d ON d.id = p.document_id
             INNER JOIN (
                SELECT document_id, MAX(page_number) AS page_number
                FROM document_pages
                WHERE document_id IN ({$placeholders})
                GROUP BY document_id
             ) last_page ON last_page.document_id = p.document_id AND last_page.page_number = p.page_number
             ORDER BY p.document_id ASC"
        );
        $statement->execute($documentIds);

        return $statement->fetchAll();
    }

    /**
     * @param array<string, mixed> $scope
     * @return list<array<string, mixed>>
     */
    private function semanticPages(string $query, array $scope): array
    {
        $vector = $this->cachedQueryEmbedding($query);
        if ($vector === []) {
            return [];
        }

        [$filterSql, $params] = $this->scopeSql($scope, 'd');
        $sql = 'SELECT e.document_id, e.content, e.embedding_json, d.*
                FROM document_embeddings e
                INNER JOIN documents d ON d.id = e.document_id
                WHERE d.deleted_at IS NULL AND d.status <> \'trash\'' . $filterSql;
        $statement = Database::connection()->prepare($sql);
        $statement->execute($params);

        $scored = [];
        foreach ($statement->fetchAll() as $row) {
            if ($this->authorizedRow($row) === null) {
                continue;
            }
            $embedding = json_decode((string) $row['embedding_json'], true);
            if (!is_array($embedding)) {
                continue;
            }
            $score = $this->cosine($vector, $embedding);
            if ($score < self::MIN_SEMANTIC_SCORE) {
                continue;
            }
            $page = $this->pageForChunk((int) $row['document_id'], (string) $row['content'], $query);
            $row['page_number'] = $page['page_number'];
            $row['text'] = $page['text'];
            $row['char_count'] = mb_strlen((string) $page['text']);
            $row['semantic_score'] = $score;
            $scored[] = $row;
        }
        usort($scored, static fn (array $a, array $b): int => $b['semantic_score'] <=> $a['semantic_score']);

        return array_slice($scored, 0, 8);
    }

    /** @return array{page_number: ?int, text: string} */
    private function pageForChunk(int $documentId, string $chunk, string $query): array
    {
        $statement = Database::connection()->prepare(
            'SELECT page_number, text FROM document_pages WHERE document_id = :id ORDER BY page_number ASC'
        );
        $statement->execute(['id' => $documentId]);
        $chunkNeedle = mb_substr(trim($chunk), 0, 160);
        $tokens = $this->query->tokens($query);
        $best = ['page_number' => null, 'text' => $chunk, 'score' => -1];
        foreach ($statement->fetchAll() as $page) {
            $text = (string) $page['text'];
            $score = 0;
            if ($chunkNeedle !== '' && mb_stripos($text, mb_substr($chunkNeedle, 0, 40)) !== false) {
                $score += 8;
            }
            foreach ($tokens as $token) {
                if (mb_stripos($text, $token) !== false) {
                    $score += 2;
                }
            }
            if ($score > $best['score']) {
                $best = ['page_number' => (int) $page['page_number'], 'text' => $text !== '' ? $text : $chunk, 'score' => $score];
            }
        }

        return ['page_number' => $best['page_number'], 'text' => (string) $best['text']];
    }

    /**
     * @param array<string, array<string, mixed>> $candidates
     * @param array<string, mixed> $row
     */
    private function pushCandidate(array &$candidates, array $row, string $query, float $baseScore): void
    {
        $document = $this->authorizedRow($row);
        if ($document === null) {
            return;
        }

        $text = trim((string) ($row['text'] ?? ''));
        $quality = trim((string) ($row['quality_notes'] ?? ''));
        if ($text === '') {
            $text = 'Teks halaman belum tersedia atau hasil pindaian kosong.';
            $quality = $quality !== '' ? $quality : 'Teks kosong atau kualitas rendah.';
        }

        $pageNumber = (int) ($row['page_number'] ?? 0);
        $versionLabel = trim((string) ($row['version_label'] ?? ''));
        $key = (int) $document['id'] . ':' . $pageNumber . ':' . $versionLabel;
        $score = $baseScore + $this->overlapScore($text . ' ' . $document['title'] . ' ' . ($document['document_number'] ?? ''), $query);
        if ($this->fuzzyTitle(mb_strtolower((string) $document['title']), $query)) {
            $score += 2.5;
        }
        $excerpt = $this->excerpt($text, $query);
        if ((int) ($row['char_count'] ?? mb_strlen($text)) < 40 || str_contains(mb_strtolower($quality), 'rendah') || str_contains(mb_strtolower($quality), 'kosong')) {
            $quality = $quality !== '' ? $quality : 'Teks halaman pendek atau hasil pindaian kurang lengkap.';
        }

        if (isset($candidates[$key]) && $candidates[$key]['score'] >= $score) {
            return;
        }

        foreach ($candidates as $existing) {
            if ((int) ($existing['document_id'] ?? 0) !== (int) $document['id']) {
                continue;
            }
            if ((int) ($existing['page_number'] ?? 0) !== $pageNumber) {
                continue;
            }
            if ((string) ($existing['version_label'] ?? '') === $versionLabel && $this->nearDuplicate((string) $existing['excerpt'], $excerpt) && ($existing['score'] ?? 0) >= $score) {
                return;
            }
        }

        $candidates[$key] = [
            'document_id' => (int) $document['id'],
            'page_number' => $pageNumber > 0 ? $pageNumber : null,
            'excerpt' => $excerpt,
            'score' => $score,
            'quality' => $quality,
            'version_label' => $versionLabel,
            'semantic_score' => (float) ($row['semantic_score'] ?? 0),
            'title' => $document['title'],
            'document_number' => $document['document_number'] ?? '',
            'owner_id' => $document['owner_id'] ?? null,
            'visibility' => $document['visibility'] ?? '',
            'department_id' => $document['department_id'] ?? null,
            'confidentiality' => $document['confidentiality'] ?? '',
            'id' => (int) $document['id'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $intent
     * @param array<string, mixed> $scope
     */
    private function isRelevant(array $row, string $query, array $intent, array $scope): bool
    {
        $intentName = (string) ($intent['intent'] ?? 'lookup');
        if (!empty($intent['requested_page']) && (int) ($row['page_number'] ?? 0) === (int) $intent['requested_page']) {
            return true;
        }
        if (!empty($intent['last_page'])) {
            return true;
        }
        if (in_array($intentName, ['summarize', 'explain'], true) && ($scope['document_ids'] ?? []) !== []) {
            return true;
        }
        $haystack = mb_strtolower((string) ($row['title'] ?? '') . ' ' . ($row['document_number'] ?? '') . ' ' . ($row['excerpt'] ?? ''));
        $title = mb_strtolower((string) ($row['title'] ?? ''));
        $tokens = $this->distinctiveTokens($query);
        $hits = 0;
        foreach ($tokens as $token) {
            if (str_contains($haystack, $token) || $this->fuzzyContains($haystack, $token)) {
                $hits++;
            }
        }
        $titleHits = 0;
        foreach ($tokens as $token) {
            if (mb_strlen($token) >= 2 && !$this->isGenericToken($token) && (str_contains($title, $token) || $this->fuzzyContains($title, $token))) {
                $titleHits++;
            }
        }
        $titleHit = $titleHits > 0 || $this->fuzzyTitle($title, $query);

        if (!empty($intent['compare_versions'])) {
            return $this->matchesVersionComparison($row, $query, $haystack, $title);
        }

        if ((float) ($row['semantic_score'] ?? 0) >= 0.58 && $hits >= 2) {
            return true;
        }
        if ($tokens === []) {
            return (float) ($row['score'] ?? 0) >= self::MIN_KEYWORD_SCORE;
        }
        if (count($tokens) >= 3) {
            return $hits >= 2 || $titleHits >= 2;
        }
        if ($hits >= 2 || $titleHits >= 2) {
            return true;
        }
        if ($hits >= 1 && (float) ($row['score'] ?? 0) >= self::MIN_KEYWORD_SCORE) {
            return true;
        }

        return $titleHits >= 1;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function matchesVersionComparison(array $row, string $query, string $haystack, string $title): bool
    {
        $topicTokens = $this->versionTopicTokens($query);
        $topicHit = $topicTokens === [];
        foreach ($topicTokens as $token) {
            if (str_contains($haystack, $token) || str_contains($title, $token) || $this->fuzzyContains($haystack, $token) || $this->fuzzyContains($title, $token)) {
                $topicHit = true;
                break;
            }
        }
        if (!$topicHit) {
            return false;
        }
        if (trim((string) ($row['version_label'] ?? '')) !== '') {
            return true;
        }

        return $this->hasVersionEvidence($haystack);
    }

    /** @return list<string> */
    private function versionTopicTokens(string $query): array
    {
        $skip = [
            'versi', 'lama', 'baru', 'revisi', 'perubahan', 'sebelumnya', 'awal', 'terbaru',
            'perbandingan', 'banding', 'selisih', 'perbedaan', 'bandingkan', 'spesifikasi',
            'spek', 'rincian', 'versus',
        ];
        $tokens = [];
        foreach ($this->query->tokens($query) as $token) {
            $token = mb_strtolower($token);
            if (in_array($token, $skip, true) || $this->isGenericToken($token) || mb_strlen($token) < 3) {
                continue;
            }
            $tokens[$token] = $token;
        }

        return array_values($tokens);
    }

    private function hasVersionEvidence(string $haystack): bool
    {
        return preg_match('/\bversi\s+(lama|baru|sebelumnya|awal|terbaru)\b/u', $haystack) === 1
            || preg_match('/\b(versi lama dan baru|perbandingan versi)\b/u', $haystack) === 1;
    }

    /**
     * @param array<string, mixed> $intent
     * @param list<array<string, mixed>> $sources
     */
    private function compareReady(array $intent, array $sources, int $documentCount): bool
    {
        if (($intent['intent'] ?? '') !== 'compare') {
            return true;
        }
        if (!empty($intent['compare_versions'])) {
            $labels = [];
            foreach ($sources as $source) {
                $label = trim((string) ($source['version_label'] ?? ''));
                $labels[$label === '' ? 'current' : $label] = true;
            }

            return count($labels) >= 2;
        }

        return $documentCount >= 2;
    }

    private function isGenericToken(string $token): bool
    {
        return in_array(mb_strtolower($token), ['laporan', 'dokumen', 'surat', 'arsip', 'halaman', 'sample', 'uji', 'data', 'isi', 'audit', 'pada'], true);
    }

    /** @return list<string> */
    private function distinctiveTokens(string $query): array
    {
        $generic = ['laporan', 'dokumen', 'surat', 'arsip', 'halaman', 'sample', 'uji', 'data', 'isi', 'audit', 'pada'];
        $tokens = [];
        foreach (array_merge($this->query->identifiers($query), $this->query->tokens($query), $this->query->expandSynonyms($query)) as $token) {
            $token = mb_strtolower($token);
            if (in_array($token, $generic, true) || mb_strlen($token) < 2) {
                continue;
            }
            $tokens[$token] = $token;
        }

        return array_values($tokens);
    }

    /**
     * @param list<array<string, mixed>> $ranked
     * @param array<string, mixed> $intent
     * @param array<string, mixed> $scope
     * @return list<array<string, mixed>>
     */
    private function limitResults(array $ranked, array $intent, array $scope): array
    {
        $intentName = (string) ($intent['intent'] ?? 'lookup');
        $maxPages = match ($intentName) {
            'compare' => 8,
            'summarize', 'analysis' => 6,
            default => 4,
        };
        $maxDocs = match ($intentName) {
            'compare' => 4,
            'analysis' => 4,
            default => ($scope['mode'] ?? '') === 'archive' ? 3 : 2,
        };

        $mentioned = [];
        if ($intentName === 'compare') {
            $mentioned = $scope['document_ids'] ?? [];
            if (!is_array($mentioned) || $mentioned === []) {
                $mentioned = [];
            }
        }

        $picked = [];
        $perDoc = [];
        foreach ($ranked as $row) {
            $documentId = (int) $row['document_id'];
            if ($mentioned !== [] && !in_array($documentId, array_map('intval', $mentioned), true)) {
                continue;
            }
            if (!isset($perDoc[$documentId]) && count($perDoc) >= $maxDocs) {
                continue;
            }
            $perDoc[$documentId] = ($perDoc[$documentId] ?? 0) + 1;
            if ($intentName === 'compare' && $perDoc[$documentId] > 3) {
                continue;
            }
            $picked[] = $row;
            if (count($picked) >= $maxPages) {
                break;
            }
        }

        return $picked;
    }

    /**
     * @param list<array<string, mixed>> $picked
     * @param list<array<string, mixed>> $relevant
     * @param array<string, mixed> $intent
     * @param array<string, mixed> $scope
     * @return list<array<string, mixed>>
     */
    private function ensureCompareCoverage(array $picked, array $relevant, array $intent, array $scope, string $query): array
    {
        if (($intent['intent'] ?? '') !== 'compare') {
            return $picked;
        }

        $needed = $scope['document_ids'] ?? [];
        if (!is_array($needed) || $needed === []) {
            $needed = $this->mentionedDocumentIds($query, $scope);
        }
        if ($needed === []) {
            return $picked;
        }

        $have = array_map(static fn (array $row): int => (int) $row['document_id'], $picked);
        foreach ($needed as $documentId) {
            $documentId = (int) $documentId;
            if (in_array($documentId, $have, true)) {
                continue;
            }
            foreach ($relevant as $row) {
                if ((int) $row['document_id'] === $documentId) {
                    $picked[] = $row;
                    $have[] = $documentId;
                    break;
                }
            }
            if (!in_array($documentId, $have, true)) {
                foreach ($this->leadingPages([$documentId], 2) as $row) {
                    $tmp = [];
                    $this->pushCandidate($tmp, $row, $query, 3.6);
                    foreach ($tmp as $candidate) {
                        $picked[] = $candidate;
                        $have[] = $documentId;
                        break;
                    }
                }
            }
        }

        return array_slice($picked, 0, 8);
    }

    /**
     * @param array<string, mixed> $scope
     * @return list<int>
     */
    private function mentionedDocumentIds(string $query, array $scope): array
    {
        [$filterSql, $params] = $this->scopeSql($scope);
        $statement = Database::connection()->prepare(
            'SELECT d.* FROM documents d WHERE d.deleted_at IS NULL AND d.status <> \'trash\'' . $filterSql . ' LIMIT 80'
        );
        $statement->execute($params);
        $ids = [];
        $lower = mb_strtolower($query);
        foreach ($statement->fetchAll() as $row) {
            if ($this->authorizedRow($row) === null) {
                continue;
            }
            $title = mb_strtolower((string) $row['title']);
            $number = mb_strtolower((string) ($row['document_number'] ?? ''));
            if (($title !== '' && str_contains($lower, $title)) || ($number !== '' && str_contains($lower, $number))) {
                $ids[] = (int) $row['id'];
            }
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $scope
     * @return list<array<string, mixed>>
     */
    private function previousVersionPages(string $query, array $scope): array
    {
        $ids = $scope['document_ids'] ?? [];
        if (!is_array($ids) || $ids === []) {
            $ids = $this->mentionedDocumentIds($query, $scope);
        }
        $rows = [];
        foreach ($ids as $documentId) {
            $document = $this->context->authorizedDocument((int) $documentId);
            if ($document === null) {
                continue;
            }
            $versions = Database::connection()->prepare(
                'SELECT * FROM document_versions WHERE document_id = :id ORDER BY version_number ASC'
            );
            $versions->execute(['id' => (int) $documentId]);
            $all = $versions->fetchAll();
            if (count($all) < 2) {
                continue;
            }
            $previous = $all[count($all) - 2];
            $text = $this->extractVersionText($previous);
            if ($text === '') {
                continue;
            }
            $document['page_number'] = 1;
            $document['text'] = $text;
            $document['char_count'] = mb_strlen($text);
            $document['quality_notes'] = 'Teks versi sebelumnya.';
            $document['version_label'] = (string) ($previous['label'] ?? ('v' . $previous['version_number']));
            $document['keyword_score'] = 7.5;
            $rows[] = $document;
        }

        return $rows;
    }

    /** @param array<string, mixed> $scope */
    private function versionAvailabilityNote(array $scope, string $query): string
    {
        $ids = $scope['document_ids'] ?? [];
        if (!is_array($ids) || $ids === []) {
            $ids = $this->mentionedDocumentIds($query, $scope);
        }
        if ($ids === []) {
            return '';
        }
        foreach ($ids as $documentId) {
            $count = Database::connection()->prepare('SELECT COUNT(*) FROM document_versions WHERE document_id = :id');
            $count->execute(['id' => (int) $documentId]);
            if ((int) $count->fetchColumn() < 2) {
                return 'Dokumen yang diminta hanya memiliki satu versi tersimpan, jadi perbandingan versi lama dan baru belum dapat dilakukan.';
            }
        }

        return '';
    }

    /** @param array<string, mixed> $version */
    private function extractVersionText(array $version): string
    {
        try {
            $path = $this->storage->absolutePath('originals', (string) $version['original_disk_path']);
        } catch (\Throwable) {
            return '';
        }
        if (!is_file($path)) {
            return '';
        }

        return mb_substr($this->extractor->extract($path, (string) $version['extension']), 0, 4000);
    }

    private function overlapScore(string $haystack, string $query): float
    {
        $score = 0.0;
        $lower = mb_strtolower($haystack);
        foreach ($this->query->identifiers($query) as $identifier) {
            if (mb_stripos($haystack, $identifier) !== false) {
                $score += 5;
            }
        }
        foreach ($this->query->tokens($query) as $token) {
            if (str_contains($lower, $token)) {
                $score += mb_strlen($token) >= 4 ? 1.5 : 0.8;
            } elseif ($this->fuzzyContains($lower, $token)) {
                $score += 1.0;
            }
        }

        return $score;
    }

    private function excerpt(string $text, string $query): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        $needles = array_merge($this->query->identifiers($query), $this->query->tokens($query), $this->query->expandSynonyms($query));
        $position = null;
        foreach ($needles as $needle) {
            $found = mb_stripos($text, $needle);
            if ($found !== false) {
                $position = (int) $found;
                break;
            }
        }
        $start = $position === null ? 0 : max(0, $position - 100);

        return mb_substr($text, $start, 720);
    }

    private function nearDuplicate(string $a, string $b): bool
    {
        similar_text(mb_strtolower($a), mb_strtolower($b), $percent);

        return $percent >= 92;
    }

    private function fuzzyContains(string $haystack, string $token): bool
    {
        if (mb_strlen($token) < 5) {
            return false;
        }
        foreach (preg_split('/[^\p{L}\p{N}]+/u', $haystack) ?: [] as $word) {
            if ($word === '' || abs(mb_strlen($word) - mb_strlen($token)) > 2) {
                continue;
            }
            if (levenshtein(mb_substr($word, 0, 32), mb_substr($token, 0, 32)) <= 1) {
                return true;
            }
        }

        return false;
    }

    private function fuzzyTitle(string $title, string $query): bool
    {
        $title = trim($title);
        if ($title === '') {
            return false;
        }
        similar_text($title, mb_strtolower($query), $percent);
        if ($percent >= 55) {
            return true;
        }
        foreach ($this->query->tokens($query) as $token) {
            if ($this->isGenericToken($token)) {
                continue;
            }
            if ($this->fuzzyContains($title, $token)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $scope
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function scopeSql(array $scope, string $alias = 'd'): array
    {
        $ids = $scope['document_ids'] ?? [];
        if (!is_array($ids) || $ids === []) {
            return ['', []];
        }
        $placeholders = [];
        $params = [];
        foreach (array_values($ids) as $index => $id) {
            $key = 'doc_' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = (int) $id;
        }

        return [' AND ' . $alias . '.id IN (' . implode(',', $placeholders) . ')', $params];
    }

    /** @param array<string, mixed> $row */
    private function authorizedRow(array $row): ?array
    {
        $documentId = (int) ($row['id'] ?? $row['document_id'] ?? 0);
        if ($documentId < 1) {
            return null;
        }
        if (!AccessService::canAccessDocument($row, 'documents.read')) {
            return $this->context->authorizedDocument($documentId);
        }
        if (!$this->intel->allowsAi($row)) {
            return null;
        }

        return $row;
    }

    /** @param array<string, mixed> $scope */
    private function queueMissingEmbeddings(array $scope): void
    {
        $ids = $scope['document_ids'] ?? [];
        $sql = 'SELECT d.id
                FROM documents d
                LEFT JOIN document_embeddings e ON e.document_id = d.id
                LEFT JOIN document_search_index i ON i.document_id = d.id
                WHERE d.deleted_at IS NULL AND d.status <> \'trash\'
                  AND (e.id IS NULL OR CHAR_LENGTH(COALESCE(i.body, \'\')) > 9600)';
        $params = [];
        if (is_array($ids) && $ids !== []) {
            [$filter, $params] = $this->scopeSql($scope);
            $sql .= $filter;
        }
        $sql .= ' GROUP BY d.id LIMIT 1';
        $statement = Database::connection()->prepare($sql);
        $statement->execute($params);
        foreach ($statement->fetchAll() as $row) {
            $document = $this->context->authorizedDocument((int) $row['id']);
            if ($document === null) {
                continue;
            }
            $this->queue->push(ProcessEmbeddingJob::class, ['document_id' => (int) $row['id']], 'ai');
        }
    }

    /** @return list<float> */
    private function cachedQueryEmbedding(string $query): array
    {
        $file = storage_path('framework/cache/qembed-' . hash('sha256', $query) . '.json');
        if (is_file($file) && filemtime($file) > time() - 3600) {
            $decoded = json_decode((string) file_get_contents($file), true);
            if (is_array($decoded) && isset($decoded['vector']) && is_array($decoded['vector'])) {
                return array_map('floatval', $decoded['vector']);
            }
        }

        $vector = $this->embeddings->embedQuery($query);
        if ($vector === []) {
            return [];
        }
        $directory = dirname($file);
        if (!is_dir($directory)) {
            mkdir($directory, 0750, true);
        }
        file_put_contents($file, json_encode(['vector' => $vector]), LOCK_EX);

        return $vector;
    }

    /** @param list<string> $tokens @param list<string> $identifiers */
    private function booleanQuery(array $tokens, array $identifiers): string
    {
        $parts = [];
        foreach (array_slice(array_merge($identifiers, $tokens), 0, 8) as $token) {
            $clean = preg_replace('/[^\p{L}\p{N}]+/u', '', $token) ?? '';
            if (mb_strlen($clean) < 2 || $this->isGenericToken($clean)) {
                continue;
            }
            $parts[] = mb_strlen($clean) >= 3 ? $clean . '*' : $clean;
        }

        return implode(' ', $parts);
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

    /** @param array<string, mixed> $scope @param array<string, mixed> $intent */
    private function cacheKey(string $query, array $scope, array $intent, int $userId): string
    {
        $user = Auth::user() ?? [];
        $fingerprint = [
            'user' => $userId,
            'roles' => $user['role_slugs'] ?? [],
            'permissions' => $user['permissions'] ?? [],
            'mode' => $scope['mode'] ?? 'archive',
            'docs' => $scope['document_ids'] ?? [],
            'intent' => $intent['intent'] ?? '',
            'page' => $intent['requested_page'] ?? null,
            'last_page' => !empty($intent['last_page']),
            'versions' => !empty($intent['compare_versions']),
            'query' => $query,
            'confidential' => (bool) Config::get('gemini.allow_confidential', false),
            'v' => 3,
        ];

        return hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_UNICODE) ?: $query);
    }

    /** @return array{sources: list<array<string, mixed>>, documents: int, pages: int, compare_ready: bool, notes: list<string>}|null */
    private function readCache(string $key, int $userId): ?array
    {
        $statement = Database::connection()->prepare(
            'SELECT payload_json FROM chat_retrieval_cache WHERE cache_key = :cache_key AND user_id = :user_id AND expires_at > :now LIMIT 1'
        );
        $statement->execute([
            'cache_key' => $key,
            'user_id' => $userId,
            'now' => date('Y-m-d H:i:s'),
        ]);
        $payload = $statement->fetchColumn();
        if (!is_string($payload) || $payload === '') {
            return null;
        }
        $decoded = json_decode($payload, true);
        if (!is_array($decoded) || !isset($decoded['sources']) || !is_array($decoded['sources'])) {
            return null;
        }

        $sources = [];
        foreach ($decoded['sources'] as $source) {
            $document = $this->context->authorizedDocument((int) ($source['document_id'] ?? 0));
            if ($document === null) {
                continue;
            }
            $sources[] = $source;
        }

        return [
            'sources' => $sources,
            'documents' => count(array_unique(array_column($sources, 'document_id'))),
            'pages' => count($sources),
            'compare_ready' => (bool) ($decoded['compare_ready'] ?? true),
            'notes' => is_array($decoded['notes'] ?? null) ? $decoded['notes'] : [],
        ];
    }

    /** @param array<string, mixed> $payload */
    private function writeCache(string $key, int $userId, array $payload): void
    {
        Database::connection()->prepare(
            'INSERT INTO chat_retrieval_cache (cache_key, user_id, payload_json, created_at, expires_at)
             VALUES (:cache_key, :user_id, :payload_json, :created_at, :expires_at)
             ON DUPLICATE KEY UPDATE payload_json = VALUES(payload_json), expires_at = VALUES(expires_at), user_id = VALUES(user_id)'
        )->execute([
            'cache_key' => $key,
            'user_id' => $userId,
            'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'created_at' => date('Y-m-d H:i:s'),
            'expires_at' => date('Y-m-d H:i:s', time() + 90),
        ]);
    }

    /** @return array{sources: list<array<string, mixed>>, cache_hit: bool, documents: int, pages: int, compare_ready: bool, notes: list<string>} */
    private function emptyResult(): array
    {
        return ['sources' => [], 'cache_hit' => false, 'documents' => 0, 'pages' => 0, 'compare_ready' => false, 'notes' => []];
    }
}
