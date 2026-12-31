<?php

declare(strict_types=1);

namespace App\Services\OCR;

interface OcrEngineInterface
{
    public function name(): string;

    public function isAvailable(): bool;

    /**
     * @return array{text: string, engine: string, language: string, available: bool}
     */
    public function recognize(string $absolutePath, ?string $language = null): array;
}
