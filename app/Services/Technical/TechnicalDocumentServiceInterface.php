<?php

declare(strict_types=1);

namespace App\Services\Technical;

interface TechnicalDocumentServiceInterface
{
    public function analyze(int $documentId): array;
}
