<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\AI\DocumentIntelligenceService;

final class ProcessAiJob extends AbstractJob
{
    public function handle(array $payload): void
    {
        $documentId = (int) ($payload['document_id'] ?? 0);
        if ($documentId > 0) {
            (new DocumentIntelligenceService())->analyze($documentId);
        }
    }

    public function queueName(): string
    {
        return 'ai';
    }
}
