<?php

declare(strict_types=1);

namespace App\Controllers\AI;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\StreamResponse;
use App\Services\Access\AccessService;
use App\Services\AI\ChatContextService;
use App\Services\AI\ChatService;
use App\Services\AI\ChatTimer;
use App\Services\AI\DocumentIntelligenceService;
use App\Services\AI\GeminiClient;
use App\Services\Document\DocumentService;

final class AiController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('documents.read');

        return $this->redirect('/ai/chat');
    }

    public function analyze(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('ai.process');
        $documentId = (int) $request->input('document_id');
        (new DocumentIntelligenceService())->analyze($documentId);
        Session::flash('success', 'Analisis AI selesai.');

        return $this->redirect($documentId > 0 ? '/documents/' . $documentId : '/documents');
    }

    public function review(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('documents.approve');
        $analysisId = (int) $params['id'];
        (new DocumentIntelligenceService())->review($analysisId, $request->all(), (int) Auth::id());
        Session::flash('success', 'Hasil AI diverifikasi.');
        $statement = Database::connection()->prepare('SELECT document_id FROM ai_analysis_results WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $analysisId]);
        $documentId = (int) $statement->fetchColumn();

        return $this->redirect($documentId > 0 ? '/documents/' . $documentId : '/documents');
    }

    public function chat(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('documents.read');
        $chat = new ChatService();
        $contextService = new ChatContextService();
        $requestedDocumentId = (int) $request->query('document_id', 0);
        $requestedDocument = $requestedDocumentId > 0 ? $contextService->authorizedDocument($requestedDocumentId) : null;

        $conversations = $chat->conversations((int) Auth::id());
        $currentId = (int) ($params['id'] ?? 0);
        if ($currentId < 1 && $requestedDocument !== null) {
            $currentId = $chat->create((int) Auth::id(), 'Tanya: ' . mb_substr((string) $requestedDocument['title'], 0, 80));
            $contextService->persist($currentId, [
                'mode' => 'document',
                'document_ids' => [(int) $requestedDocument['id']],
                'active_document' => $requestedDocument,
                'selected_documents' => [],
                'label' => $contextService->label('document', $requestedDocument, []),
            ]);

            return $this->redirect('/ai/chat/' . $currentId);
        }
        if ($currentId < 1) {
            $currentId = (int) ($conversations[0]['id'] ?? 0);
        }

        $messages = $currentId > 0 ? $chat->messages($currentId) : [];
        $current = $currentId > 0 ? $chat->conversation($currentId, (int) Auth::id()) : null;
        if ($current !== null && $requestedDocument !== null) {
            $contextService->persist($currentId, [
                'mode' => 'document',
                'document_ids' => [(int) $requestedDocument['id']],
                'active_document' => $requestedDocument,
                'selected_documents' => [],
                'label' => $contextService->label('document', $requestedDocument, []),
            ]);
            $current = $chat->conversation($currentId, (int) Auth::id());
        }

        $documents = (new DocumentService())->paginate(['status' => 'active'], 1, 50)['items'];
        if ($requestedDocument !== null) {
            $ids = array_map(static fn (array $document): int => (int) $document['id'], $documents);
            if (!in_array((int) $requestedDocument['id'], $ids, true)) {
                array_unshift($documents, $requestedDocument);
            }
        }

        $scope = $current !== null
            ? $contextService->resolve($current, [
                'context_mode' => $current['context_mode'] ?? 'archive',
                'active_document_id' => $current['active_document_id'] ?? 0,
                'document_ids' => $contextService->storedDocumentIds((int) $current['id']),
            ])
            : ['mode' => 'archive', 'document_ids' => [], 'active_document' => null, 'selected_documents' => [], 'label' => 'Mencari di: Seluruh Arsip'];

        return $this->view('ai/chat', [
            'title' => 'Arsip Pintar AI',
            'activeNav' => 'ai',
            'breadcrumb' => 'Arsip Pintar > Arsip Pintar AI',
            'conversations' => $conversations,
            'current' => $current,
            'messages' => $messages,
            'documents' => $documents,
            'scope' => $scope,
            'pageScript' => 'chat.js',
            'bodyClass' => 'page-chat',
        ]);
    }

    public function startChat(Request $request, array $params = []): Response
    {
        $id = (new ChatService())->create((int) Auth::id(), (string) $request->input('title', 'Percakapan baru'));

        return $this->redirect('/ai/chat/' . $id);
    }

    public function ask(Request $request, array $params = []): Response
    {
        (new ChatService())->ask((int) $params['id'], (int) Auth::id(), (string) $request->input('question', ''), $this->chatInput($request));

        return $this->redirect('/ai/chat/' . $params['id']);
    }

    public function renameChat(Request $request, array $params = []): Response
    {
        (new ChatService())->rename((int) $params['id'], (int) Auth::id(), (string) $request->input('title', ''));

        return $this->redirect('/ai/chat/' . $params['id']);
    }

    public function deleteChat(Request $request, array $params = []): Response
    {
        (new ChatService())->delete((int) $params['id'], (int) Auth::id());

        return $this->redirect('/ai/chat');
    }

    public function clearChat(Request $request, array $params = []): Response
    {
        (new ChatService())->clear((int) $params['id'], (int) Auth::id());

        return $this->redirect('/ai/chat/' . $params['id']);
    }

    public function stream(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('documents.read');
        $conversationId = (int) $params['id'];
        $userId = (int) Auth::id();
        $question = (string) $request->input('question', '');
        $input = $this->chatInput($request);
        $chat = new ChatService();
        $chat->conversation($conversationId, $userId);

        return new StreamResponse(static function () use ($chat, $conversationId, $userId, $question, $input): void {
            $timer = new ChatTimer();
            $emit = static function (string $event, array $payload): void {
                echo 'event: ' . $event . "\n";
                echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            };
            $emit('status', ['message' => 'Memahami pertanyaan…']);
            try {
                $prepared = $chat->prepare($conversationId, $userId, $question, $input, true, $emit, $timer);
            } catch (\Throwable $exception) {
                $emit('error', ['message' => $exception->getMessage()]);
                $timer->log(['conversation_id' => $conversationId, 'stage' => 'prepare_failed']);
                return;
            }
            $emit('status', ['message' => 'Menyusun jawaban…']);
            if ($prepared['prompt'] === null) {
                $saved = $chat->complete($conversationId, $prepared['fallback'], $prepared['sources'], 'complete', !empty($prepared['allow_sensitive']), $prepared['intent']);
                $saved['context'] = $prepared['context'];
                $emit('done', $saved);
                $timer->mark('complete');
                $timer->log(['conversation_id' => $conversationId, 'intent' => $prepared['intent']['intent'] ?? '', 'sources' => count($prepared['sources']), 'gemini' => false]);
                return;
            }
            $text = '';
            $firstToken = false;
            $result = ['usage' => ['input_tokens' => 0, 'output_tokens' => 0]];
            try {
                $timer->mark('gemini');
                $result = (new GeminiClient())->stream($prepared['prompt'], static function (string $token) use (&$text, &$firstToken, $emit, $timer): void {
                    if (!$firstToken) {
                        $timer->mark('first_chunk');
                        $firstToken = true;
                    }
                    $text .= $token;
                    $emit('token', ['text' => $token]);
                }, ['task' => $prepared['task']]);
                $status = !empty($result['cancelled']) ? 'cancelled' : 'complete';
                $answer = trim($text) !== '' ? trim($text) : $prepared['fallback'];
                $saved = $chat->complete($conversationId, $answer, $prepared['sources'], $status, !empty($prepared['allow_sensitive']), $prepared['intent']);
                $saved['context'] = $prepared['context'];
                $saved['basis'] = $saved['basis'] ?? ($prepared['context']['basis'] ?? 'archive');
                $emit($status === 'cancelled' ? 'cancelled' : 'done', $saved);
            } catch (\Throwable $exception) {
                $saved = $chat->complete($conversationId, $exception->getMessage(), $prepared['sources'], 'failed', !empty($prepared['allow_sensitive']), $prepared['intent']);
                $emit('error', ['message' => $exception->getMessage(), 'message_id' => $saved['message_id']]);
            }
            $timer->mark('complete');
            $timer->log([
                'conversation_id' => $conversationId,
                'intent' => $prepared['intent']['intent'] ?? '',
                'sources' => count($prepared['sources']),
                'task' => $prepared['task'],
                'prompt_chars' => is_string($prepared['prompt'] ?? null) ? mb_strlen((string) $prepared['prompt']) : 0,
                'input_tokens' => $result['usage']['input_tokens'] ?? 0,
                'output_tokens' => $result['usage']['output_tokens'] ?? 0,
            ]);
        });
    }

    public function regenerate(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('documents.read');
        $conversationId = (int) $params['id'];
        $userId = (int) Auth::id();
        $chat = new ChatService();
        $conversation = $chat->conversation($conversationId, $userId);
        $previousAssistantId = $chat->lastAssistantId($conversationId, $userId);
        $messages = $chat->messages($conversationId);
        $question = '';
        for ($i = count($messages) - 1; $i >= 0; $i--) {
            if (($messages[$i]['role'] ?? '') === 'user') {
                $question = (string) $messages[$i]['content'];
                break;
            }
        }
        $input = $this->chatInput($request);
        if (($input['context_mode'] ?? '') === '') {
            $input['context_mode'] = (string) ($conversation['context_mode'] ?? 'archive');
            $input['active_document_id'] = (int) ($conversation['active_document_id'] ?? 0);
            $input['document_ids'] = (new ChatContextService())->storedDocumentIds($conversationId);
        }

        return new StreamResponse(static function () use ($chat, $conversationId, $userId, $question, $input, $previousAssistantId): void {
            $timer = new ChatTimer();
            $emit = static function (string $event, array $payload): void {
                echo 'event: ' . $event . "\n";
                echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            };
            $emit('status', ['message' => 'Memahami pertanyaan…']);
            try {
                $prepared = $chat->prepare($conversationId, $userId, $question, $input, false, $emit, $timer);
            } catch (\Throwable $exception) {
                $emit('error', ['message' => $exception->getMessage()]);
                return;
            }
            $emit('status', ['message' => 'Menyusun jawaban…']);
            $text = '';
            if ($prepared['prompt'] === null) {
                $saved = $chat->complete($conversationId, $prepared['fallback'], $prepared['sources'], 'complete', !empty($prepared['allow_sensitive']), $prepared['intent']);
                $chat->dropAssistant($previousAssistantId, $conversationId, $userId);
                $saved['context'] = $prepared['context'];
                $emit('done', $saved);
                $timer->mark('complete');
                $timer->log(['conversation_id' => $conversationId, 'regenerate' => true, 'gemini' => false]);
                return;
            }
            try {
                $timer->mark('gemini');
                $firstToken = false;
                (new GeminiClient())->stream($prepared['prompt'], static function (string $token) use (&$text, &$firstToken, $emit, $timer): void {
                    if (!$firstToken) {
                        $timer->mark('first_chunk');
                        $firstToken = true;
                    }
                    $text .= $token;
                    $emit('token', ['text' => $token]);
                }, ['task' => $prepared['task']]);
                $saved = $chat->complete($conversationId, trim($text) ?: $prepared['fallback'], $prepared['sources'], 'complete', !empty($prepared['allow_sensitive']), $prepared['intent']);
                $chat->dropAssistant($previousAssistantId, $conversationId, $userId);
                $saved['context'] = $prepared['context'];
                $emit('done', $saved);
            } catch (\Throwable $exception) {
                $emit('error', ['message' => $exception->getMessage()]);
            }
            $timer->mark('complete');
            $timer->log(['conversation_id' => $conversationId, 'regenerate' => true, 'sources' => count($prepared['sources'])]);
        });
    }

    public function saveContext(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('documents.read');
        $chat = new ChatService();
        $conversationId = (int) $params['id'];
        $conversation = $chat->conversation($conversationId, (int) Auth::id());
        $context = new ChatContextService();
        $scope = $context->resolve($conversation, $this->chatInput($request));
        $context->persist($conversationId, $scope);

        return Response::json([
            'success' => true,
            'mode' => $scope['mode'],
            'label' => $scope['label'],
            'document_ids' => $scope['document_ids'],
            'active_document_id' => (int) ($scope['active_document']['id'] ?? 0),
        ]);
    }

    public function feedback(Request $request, array $params = []): Response
    {
        (new ChatService())->feedback((int) $request->input('message_id'), (int) Auth::id(), (string) $request->input('feedback', ''));
        if (strtolower((string) $request->header('X-Requested-With', '')) === 'xmlhttprequest') {
            return Response::json(['success' => true, 'message' => 'Umpan balik disimpan.']);
        }
        Session::flash('success', 'Umpan balik disimpan.');

        return $this->redirect('/ai/chat/' . $params['id']);
    }

    /** @return array<string, mixed> */
    private function chatInput(Request $request): array
    {
        $ids = $request->input('document_ids', []);

        return [
            'context_mode' => (string) $request->input('context_mode', ''),
            'active_document_id' => (int) $request->input('active_document_id', 0),
            'document_ids' => is_array($ids) ? array_map('intval', $ids) : [],
        ];
    }
}
