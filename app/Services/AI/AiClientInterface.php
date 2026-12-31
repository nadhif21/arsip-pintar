<?php

declare(strict_types=1);

namespace App\Services\AI;

interface AiClientInterface
{
    public function isConfigured(): bool;

    /**
     * @param array<string, mixed> $options
     * @return array{text: string, model: string, configured: bool}
     */
    public function generate(string $prompt, array $options = []): array;
}
