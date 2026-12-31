<?php

declare(strict_types=1);

namespace App\Services\OCR;

use App\Core\Config;
use App\Core\Logger;

final class TesseractOcrEngine implements OcrEngineInterface
{
    public function name(): string
    {
        return 'tesseract';
    }

    public function isAvailable(): bool
    {
        if (!shell_function_enabled('exec')) {
            return false;
        }

        $binary = $this->binary();
        if ($binary !== 'tesseract' && is_file($binary)) {
            return true;
        }

        $command = $this->versionCommand($binary);
        $output = [];
        $code = 1;
        run_shell_command($command, $output, $code);

        return $code === 0;
    }

    public function recognize(string $absolutePath, ?string $language = null): array
    {
        if (!$this->isAvailable()) {
            return [
                'text' => '',
                'engine' => $this->name(),
                'language' => $language ?? (string) Config::get('ocr.language', 'ind+eng'),
                'available' => false,
                'confidence' => null,
            ];
        }

        if (!is_file($absolutePath)) {
            throw new \RuntimeException('Berkas OCR tidak ditemukan.');
        }

        $binary = $this->binary();
        $lang = $language ?? (string) Config::get('ocr.language', 'ind+eng');
        $timeout = (int) Config::get('ocr.timeout', 60);
        $outputBase = storage_path('ocr/' . bin2hex(random_bytes(8)));
        $tessdata = (string) Config::get('ocr.tessdata_prefix', '');

        if ($tessdata !== '' && is_dir($tessdata)) {
            putenv('TESSDATA_PREFIX=' . $tessdata);
        }

        $command = sprintf(
            '%s %s %s -l %s --psm 6 tsv 2>&1',
            escapeshellarg($binary),
            escapeshellarg($absolutePath),
            escapeshellarg($outputBase),
            escapeshellarg($lang)
        );

        $started = time();
        $output = [];
        $code = 1;
        run_shell_command($command, $output, $code);
        if ((time() - $started) > $timeout) {
            Logger::warning('Proses Tesseract melebihi batas waktu yang dikonfigurasi.');
        }

        $tsvFile = $outputBase . '.tsv';
        $txtFile = $outputBase . '.txt';
        $text = '';
        $confidence = null;
        $pages = [];
        if (is_file($tsvFile)) {
            $rawTsv = (string) file_get_contents($tsvFile);
            $pages = $this->parseTsvPages($rawTsv);
            [$text, $confidence] = $this->parseTsv($rawTsv);
            unlink($tsvFile);
        } elseif (is_file($txtFile)) {
            $text = (string) file_get_contents($txtFile);
            unlink($txtFile);
        }

        if ($code !== 0) {
            Logger::warning('Tesseract mengembalikan kode non-nol.', ['code' => $code]);
        }

        return [
            'text' => $text,
            'engine' => $this->name(),
            'language' => $lang,
            'available' => true,
            'confidence' => $confidence,
            'pages' => $pages,
        ];
    }

    /**
     * @return list<array{page: int, text: string, confidence: float|null}>
     */
    public function recognizePages(string $absolutePath, ?string $language = null): array
    {
        $result = $this->recognize($absolutePath, $language);
        $pages = $result['pages'] ?? null;
        if (is_array($pages) && $pages !== []) {
            return $pages;
        }

        $text = (string) ($result['text'] ?? '');
        $chunks = preg_split("/\f/", $text) ?: [$text];
        $out = [];
        foreach ($chunks as $index => $chunk) {
            $out[] = [
                'page' => $index + 1,
                'text' => trim($chunk),
                'confidence' => $result['confidence'] ?? null,
            ];
        }

        return $out === [] ? [['page' => 1, 'text' => '', 'confidence' => null]] : $out;
    }

    /** @return array{0: string, 1: float|null} */
    private function parseTsv(string $tsv): array
    {
        $pages = $this->parseTsvPages($tsv);
        $words = [];
        $scores = [];
        foreach ($pages as $page) {
            if ($page['text'] !== '') {
                $words[] = $page['text'];
            }
            if ($page['confidence'] !== null) {
                $scores[] = $page['confidence'];
            }
        }

        $text = trim(implode("\n\n", $words));
        $confidence = $scores === [] ? null : round(array_sum($scores) / count($scores), 2);

        return [$text, $confidence];
    }

    /**
     * @return list<array{page: int, text: string, confidence: float|null}>
     */
    private function parseTsvPages(string $tsv): array
    {
        $lines = preg_split('/\R/', $tsv) ?: [];
        $grouped = [];
        foreach ($lines as $index => $line) {
            if ($index === 0 || trim($line) === '') {
                continue;
            }
            $cols = explode("\t", $line);
            $page = max(1, (int) ($cols[1] ?? 1));
            $word = trim((string) ($cols[11] ?? ''));
            $conf = isset($cols[10]) ? (float) $cols[10] : -1;
            if ($word === '') {
                continue;
            }
            $grouped[$page]['words'][] = $word;
            if ($conf >= 0) {
                $grouped[$page]['scores'][] = $conf;
            }
        }

        $pages = [];
        ksort($grouped);
        foreach ($grouped as $page => $data) {
            $scores = $data['scores'] ?? [];
            $pages[] = [
                'page' => (int) $page,
                'text' => trim(implode(' ', $data['words'] ?? [])),
                'confidence' => $scores === [] ? null : round(array_sum($scores) / count($scores), 2),
            ];
        }

        return $pages;
    }

    private function binary(): string
    {
        $configured = (string) Config::get('ocr.tesseract_binary', 'tesseract');
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }

        $windowsDefault = 'C:\\Program Files\\Tesseract-OCR\\tesseract.exe';
        if (PHP_OS_FAMILY === 'Windows' && is_file($windowsDefault)) {
            return $windowsDefault;
        }

        return $configured !== '' ? $configured : 'tesseract';
    }

    private function versionCommand(string $binary): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            if (is_file($binary)) {
                return escapeshellarg($binary) . ' --version >NUL 2>NUL';
            }

            return 'where ' . escapeshellarg($binary) . ' >NUL 2>NUL';
        }

        return 'command -v ' . escapeshellarg($binary) . ' >/dev/null 2>&1';
    }
}
