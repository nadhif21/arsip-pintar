<?php

declare(strict_types=1);

namespace App\Services\Reporting;

interface ReportingServiceInterface
{
    /**
     * @param array<string, mixed> $filters
     */
    public function summarize(array $filters = []): array;
}
