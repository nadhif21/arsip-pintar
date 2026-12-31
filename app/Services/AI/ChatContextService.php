<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Core\Database;
use App\Services\Access\AccessService;
use App\Services\Document\DocumentService;

final class ChatContextService
{
    public function __construct(
        private readonly DocumentService $documents = new DocumentService(),
        private readonly DocumentIntelligenceService $intel = new DocumentIntelligenceService()
    ) {
    }

    /**
     * @param array<string, mixed> $conversation
     * @param array<string, mixed> $input
     * @return array{
     *   mode: string,
     *   document_ids: list<int>,
     *   active_document: ?array<string, mixed>,
     *   selected_documents: list<array<string, mixed>>,
     *   label: string
     * }
     */
    public function resolve(array $conversation, array $input): array
    {
        $mode = (string) ($input['context_mode'] ?? '');
        if (!in_array($mode, ['archive', 'document', 'selected'], true)) {
            $mode = (string) ($conversation['context_mode'] ?? 'archive');
        }
        if (!in_array($mode, ['archive', 'document', 'selected'], true)) {
            $mode = 'archive';
        }

        $requestedIds = $this->intIds($input['document_ids'] ?? []);
        $activeId = (int) ($input['active_document_id'] ?? 0);
        if ($activeId < 1) {
            $activeId = (int) ($conversation['active_document_id'] ?? 0);
        }

        if ($mode === 'selected' && $requestedIds === []) {
            $requestedIds = $this->storedDocumentIds((int) $conversation['id']);
        }

        $active = $activeId > 0 ? $this->authorizedDocument($activeId) : null;
        if ($mode === 'document' && $active === null) {
            $mode = 'archive';
        }

        $selected = [];
        foreach ($requestedIds as $id) {
            $document = $this->authorizedDocument($id);
            if ($document !== null) {
                $selected[] = $document;
            }
        }

        if ($mode === 'selected' && $selected === []) {
            $mode = $active !== null ? 'document' : 'archive';
        }

        $documentIds = [];
        if ($mode === 'document' && $active !== null) {
            $documentIds = [(int) $active['id']];
        } elseif ($mode === 'selected') {
            $documentIds = array_map(static fn (array $document): int => (int) $document['id'], $selected);
        }

        return [
            'mode' => $mode,
            'document_ids' => $documentIds,
            'active_document' => $active,
            'selected_documents' => $selected,
            'label' => $this->label($mode, $active, $selected),
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function persist(int $conversationId, array $context): void
    {
        Database::connection()->prepare(
            'UPDATE ai_conversations
             SET context_mode = :context_mode, active_document_id = :active_document_id, updated_at = :updated_at
             WHERE id = :id'
        )->execute([
            'context_mode' => $context['mode'],
            'active_document_id' => $context['active_document']['id'] ?? null,
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $conversationId,
        ]);

        Database::connection()->prepare('DELETE FROM ai_conversation_documents WHERE conversation_id = :id')
            ->execute(['id' => $conversationId]);

        if (($context['mode'] ?? '') !== 'selected') {
            return;
        }

        $insert = Database::connection()->prepare(
            'INSERT INTO ai_conversation_documents (conversation_id, document_id) VALUES (:conversation_id, :document_id)'
        );
        foreach ($context['document_ids'] as $documentId) {
            $insert->execute([
                'conversation_id' => $conversationId,
                'document_id' => $documentId,
            ]);
        }
    }

    /** @return list<int> */
    public function storedDocumentIds(int $conversationId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT document_id FROM ai_conversation_documents WHERE conversation_id = :id'
        );
        $statement->execute(['id' => $conversationId]);

        return array_map('intval', $statement->fetchAll(\PDO::FETCH_COLUMN) ?: []);
    }

    /** @return array<string, mixed>|null */
    public function authorizedDocument(int $documentId): ?array
    {
        $document = $this->documents->find($documentId);
        if ($document === null) {
            return null;
        }
        if (!AccessService::canAccessDocument($document, 'documents.read')) {
            return null;
        }
        if (!$this->intel->allowsAi($document)) {
            return null;
        }

        return $document;
    }

    /**
     * @param array<string, mixed>|null $active
     * @param list<array<string, mixed>> $selected
     */
    public function label(string $mode, ?array $active, array $selected): string
    {
        if ($mode === 'document' && $active !== null) {
            return 'Menganalisis: ' . (string) $active['title'];
        }
        if ($mode === 'selected') {
            return 'Mencari di: ' . count($selected) . ' dokumen terpilih';
        }

        return 'Mencari di: Seluruh Arsip';
    }

    /** @param mixed $value @return list<int> */
    private function intIds(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $ids = [];
        foreach ($value as $item) {
            $id = (int) $item;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }
}
