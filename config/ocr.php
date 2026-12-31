<?php

declare(strict_types=1);

return [
    'driver' => env('OCR_DRIVER', 'auto'),
    'tesseract_binary' => env('TESSERACT_BINARY', 'tesseract'),
    'tessdata_prefix' => env('TESSDATA_PREFIX', ''),
    'language' => env('TESSERACT_LANG', 'ind+eng'),
    'timeout' => (int) env('OCR_TIMEOUT', 60),
    'browser_fallback' => (bool) env('OCR_BROWSER_FALLBACK', true),
];
