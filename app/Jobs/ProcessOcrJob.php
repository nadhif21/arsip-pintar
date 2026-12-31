<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\OCR\OcrPipeline;

final class ProcessOcrJob extends AbstractJob
{
    public function handle(array $payload): void
    {
        $documentId = (int) ($payload['document_id'] ?? 0);
        if ($documentId > 0) {
            (new OcrPipeline())->process($documentId, $payload);
        }
    }

    public function queueName(): string
    {
        return 'ocr';
    }
}
