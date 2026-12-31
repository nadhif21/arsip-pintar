<?php

declare(strict_types=1);

namespace App\Controllers\System;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\AI\GeminiClient;
use App\Services\OCR\OcrService;

final class HealthController extends Controller
{
    public function show(Request $request, array $params = []): Response
    {
        $ocr = (new OcrService())->capabilities();
        $gemini = new GeminiClient();

        $checks = [
            'app' => (string) config('app.name', 'Arsip Pintar'),
            'php' => PHP_VERSION,
            'database' => Database::isAvailable(),
            'storage_writable' => is_writable(storage_path()),
            'gemini_configured' => $gemini->isConfigured(),
            'ocr' => $ocr,
        ];

        $healthy = $checks['storage_writable'] === true;

        return $this->json([
            'success' => $healthy,
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }
}
