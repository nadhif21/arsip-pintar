<?php

declare(strict_types=1);

namespace App\Services\OCR;

use App\Core\Config;
use App\Core\Logger;
use App\Services\AI\GeminiClient;

/**
 * OCR cadangan memakai Gemini saat Tesseract tidak tersedia di hosting.
 */
final class GeminiOcrEngine implements OcrEngineInterface
{
    public function __construct(private readonly GeminiClient $client = new GeminiClient())
    {
    }

    public function name(): string
    {
        return 'gemini';
    }

    public function isAvailable(): bool
    {
        return $this->client->isConfigured();
    }

    public function recognize(string $absolutePath, ?string $language = null): array
    {
        $pages = $this->recognizePages($absolutePath, $language);
        $text = [];
        foreach ($pages as $page) {
            $text[] = (string) ($page['text'] ?? '');
        }

        return [
            'text' => trim(implode("\n\n", $text)),
            'engine' => $this->name(),
            'language' => $language ?? (string) Config::get('ocr.language', 'ind+eng'),
            'available' => $this->isAvailable(),
            'confidence' => null,
            'pages' => $pages,
        ];
    }

    /**
     * @return list<array{page: int, text: string, confidence: float|null}>
     */
    public function recognizePages(string $absolutePath, ?string $language = null): array
    {
        $language = $language ?? (string) Config::get('ocr.language', 'ind+eng');
        if (!$this->isAvailable() || !is_file($absolutePath)) {
            return [['page' => 1, 'text' => '', 'confidence' => null]];
        }

        $mime = $this->mime($absolutePath);
        if ($mime === null) {
            return [['page' => 1, 'text' => '', 'confidence' => null]];
        }

        $size = (int) filesize($absolutePath);
        if ($size <= 0 || $size > 15 * 1024 * 1024) {
            Logger::warning('Berkas OCR Gemini dilewati karena ukuran tidak didukung.', ['size' => $size]);

            return [['page' => 1, 'text' => '', 'confidence' => null]];
        }

        $prompt = 'Baca seluruh teks pada dokumen ini. Jangan meringkas dan jangan menambah isi. '
            . 'Kembalikan JSON valid dengan kunci pages berupa array objek {page, text}. '
            . 'Urutkan halaman mulai dari 1. Bahasa utama: ' . $language . '.';

        try {
            $result = $this->client->generate($prompt, [
                'task' => 'analysis',
                'json' => true,
                'thinking_budget' => 0,
                'max_output_tokens' => 8192,
                'timeout' => 90,
                'file_path' => $absolutePath,
                'file_mime' => $mime,
            ]);
            $pages = $this->parsePages((string) $result['text']);
            if ($pages !== []) {
                return $pages;
            }
        } catch (\Throwable $exception) {
            Logger::error('OCR Gemini gagal.', ['error' => $exception->getMessage()]);
        }

        return [['page' => 1, 'text' => '', 'confidence' => null]];
    }

    /**
     * @return list<array{page: int, text: string, confidence: float|null}>
     */
    private function parsePages(string $text): array
    {
        $decoded = json_decode($text, true);
        if (!is_array($decoded) && preg_match('/\{.*\}/s', $text, $match) === 1) {
            $decoded = json_decode($match[0], true);
        }
        $rows = is_array($decoded['pages'] ?? null) ? $decoded['pages'] : [];
        $pages = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $pages[] = [
                'page' => max(1, (int) ($row['page'] ?? ($index + 1))),
                'text' => trim((string) ($row['text'] ?? '')),
                'confidence' => null,
            ];
        }

        if ($pages === [] && is_array($decoded) && isset($decoded['text'])) {
            $pages[] = ['page' => 1, 'text' => trim((string) $decoded['text']), 'confidence' => null];
        }

        return $pages;
    }

    private function mime(string $path): ?string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'tif', 'tiff' => 'image/tiff',
            default => null,
        };
    }
}
