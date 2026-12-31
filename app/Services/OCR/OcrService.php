<?php

declare(strict_types=1);

namespace App\Services\OCR;

use App\Core\Config;

final class OcrService
{
    public function __construct(
        private readonly TesseractOcrEngine $tesseract = new TesseractOcrEngine(),
        private readonly GeminiOcrEngine $gemini = new GeminiOcrEngine(),
        private readonly BrowserOcrEngine $browser = new BrowserOcrEngine()
    ) {
    }

    public function resolveEngine(): OcrEngineInterface
    {
        $driver = (string) Config::get('ocr.driver', 'auto');

        return match ($driver) {
            'tesseract' => $this->tesseract,
            'gemini' => $this->gemini,
            'browser' => $this->browser,
            default => $this->tesseract->isAvailable() ? $this->tesseract : $this->browser,
        };
    }

    public function usesBrowser(): bool
    {
        return $this->resolveEngine()->name() === 'browser';
    }

    /**
     * @return array{driver: string, tesseract: bool, gemini: bool, browser_fallback: bool, browser_assets: bool}
     */
    public function capabilities(): array
    {
        return [
            'driver' => $this->resolveEngine()->name(),
            'tesseract' => $this->tesseract->isAvailable(),
            'gemini' => $this->gemini->isAvailable(),
            'browser_fallback' => $this->browser->isAvailable(),
            'browser_assets' => $this->browser->assetsReady(),
        ];
    }
}
