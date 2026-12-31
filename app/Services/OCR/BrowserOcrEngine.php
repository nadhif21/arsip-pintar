<?php

declare(strict_types=1);

namespace App\Services\OCR;

use App\Core\Config;

/**
 * OCR dijalankan di peramban memakai Tesseract.js.
 * Server hanya menyiapkan halaman dan menyimpan teks yang sudah divalidasi.
 */
final class BrowserOcrEngine implements OcrEngineInterface
{
    public function name(): string
    {
        return 'browser';
    }

    public function isAvailable(): bool
    {
        if (!(bool) Config::get('ocr.browser_fallback', true)) {
            return false;
        }

        return $this->assetsReady();
    }

    public function assetsReady(): bool
    {
        $root = public_path('assets/vendor/tesseract');

        return is_file($root . '/tesseract.min.js')
            && is_file($root . '/worker.min.js')
            && is_file($root . '/core/tesseract-core-simd-lstm.wasm.js')
            && is_file($root . '/core/tesseract-core-simd-lstm.wasm')
            && is_file($root . '/lang/ind.traineddata')
            && is_file($root . '/lang/eng.traineddata');
    }

    public function recognize(string $absolutePath, ?string $language = null): array
    {
        return [
            'text' => '',
            'engine' => $this->name(),
            'language' => $language ?? (string) Config::get('ocr.language', 'ind+eng'),
            'available' => $this->isAvailable(),
            'confidence' => null,
        ];
    }
}
