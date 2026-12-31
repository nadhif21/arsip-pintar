<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Document\PreviewService;

final class ProcessPreviewJob extends AbstractJob
{
    public function handle(array $payload): void
    {
        $documentId = (int) ($payload['document_id'] ?? 0);
        if ($documentId > 0) {
            (new PreviewService())->generate($documentId);
        }
    }

    public function queueName(): string
    {
        return 'preview';
    }
}
