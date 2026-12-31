<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Search\EmbeddingService;

final class ProcessEmbeddingJob extends AbstractJob
{
    public function handle(array $payload): void
    {
        $documentId = (int) ($payload['document_id'] ?? 0);
        if ($documentId > 0) {
            (new EmbeddingService())->index($documentId);
        }
    }
}
