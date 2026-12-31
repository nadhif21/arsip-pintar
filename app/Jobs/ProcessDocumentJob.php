<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Document\DocumentProcessingService;

final class ProcessDocumentJob extends AbstractJob
{
    public function handle(array $payload): void
    {
        $documentId = (int) ($payload['document_id'] ?? 0);
        if ($documentId > 0) {
            (new DocumentProcessingService())->run($documentId, (bool) ($payload['force'] ?? false));
        }
    }

    public function queueName(): string
    {
        return 'processing';
    }
}
