<?php

declare(strict_types=1);

namespace App\Services\Search;

interface SearchServiceInterface
{
    /**
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    public function search(string $query, array $filters = []): array;
}
