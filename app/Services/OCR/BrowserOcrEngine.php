<?php

declare(strict_types=1);

namespace App\Services\OCR;

use App\Core\Config;

/**
 * Alternatif OCR di sisi peramban.
 * Server tidak mengeksekusi OCR; klien mengirim hasil teks yang sudah divalidasi.
 * Implementasi Tesseract.js akan ditambahkan saat modul OCR dibangun.
 */
final class BrowserOcrEngine implements OcrEngineInterface
{
    public function name(): string
    {
        return 'browser';
    }

    public function isAvailable(): bool
    {
        return (bool) Config::get('ocr.browser_fallback', true);
    }

    public function recognize(string $absolutePath, ?string $language = null): array
    {
        return [
            'text' => '',
            'engine' => $this->name(),
            'language' => $language ?? (string) Config::get('ocr.language', 'ind+eng'),
            'available' => $this->isAvailable(),
        ];
    }
}
