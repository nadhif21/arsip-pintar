<?php

declare(strict_types=1);

namespace App\Services\OCR;

use App\Core\Config;

final class OcrService
{
    public function __construct(
        private readonly TesseractOcrEngine $tesseract = new TesseractOcrEngine(),
        private readonly BrowserOcrEngine $browser = new BrowserOcrEngine()
    ) {
    }

    public function resolveEngine(): OcrEngineInterface
    {
        $driver = (string) Config::get('ocr.driver', 'auto');

        return match ($driver) {
            'tesseract' => $this->tesseract,
            'browser' => $this->browser,
            default => $this->tesseract->isAvailable() ? $this->tesseract : $this->browser,
        };
    }

    /**
     * @return array{driver: string, tesseract: bool, browser_fallback: bool}
     */
    public function capabilities(): array
    {
        return [
            'driver' => $this->resolveEngine()->name(),
            'tesseract' => $this->tesseract->isAvailable(),
            'browser_fallback' => $this->browser->isAvailable(),
        ];
    }
}
