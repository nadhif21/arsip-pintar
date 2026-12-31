<?php

declare(strict_types=1);

namespace App\Services\Document;

use App\Services\OCR\OcrService;

final class PageExtractor
{
    public function __construct(
        private readonly TextExtractor $text = new TextExtractor(),
        private readonly FormatInspector $inspector = new FormatInspector(),
        private readonly OcrService $ocr = new OcrService()
    ) {
    }

    /**
     * @return array{pages: list<array<string, mixed>>, engine: string, text_kind: string, page_count: int}
     */
    public function extract(string $path, string $extension, string $language = 'ind+eng'): array
    {
        $extension = strtolower($extension);
        $inspection = $this->inspector->inspect($path, $extension);
        $kind = $inspection['text_kind'];
        $pages = [];
        $engine = 'extractor';
        $browser = $this->ocr->usesBrowser();

        if (in_array($extension, ['txt', 'csv', 'docx', 'xlsx', 'pptx', 'svg', 'geojson', 'kml', 'dxf'], true)) {
            foreach ($this->text->extractPages($path, $extension) as $page) {
                $pages[] = $this->page((int) $page['page'], (string) $page['text'], 'office', null, 'Teks diekstrak tanpa OCR.');
            }
            $engine = 'office';
        } elseif ($browser && $extension === 'pdf') {
            $pages = $this->waitingPages(max(1, (int) $inspection['page_count']));
            $engine = 'browser';
        } elseif ($extension === 'pdf' && $kind === 'digital') {
            foreach ($this->text->extractPages($path, 'pdf') as $page) {
                $pages[] = $this->page((int) $page['page'], (string) $page['text'], 'native', null, 'PDF digital.');
            }
            $engine = 'pdftotext';
        } elseif ($extension === 'pdf') {
            [$pages, $engine] = $this->ocrPdf($path, $language, $inspection['page_count']);
        } elseif ($browser && in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $pages[] = $this->waitingPage(1);
            $engine = 'browser';
        } elseif (in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $result = $this->ocr->resolveEngine()->recognize($path, $language);
            $pages[] = $this->page(1, (string) ($result['text'] ?? ''), 'ocr', $result['confidence'] ?? null, 'OCR gambar.');
            $engine = (string) ($result['engine'] ?? 'ocr');
        } elseif ($browser && in_array($extension, ['tif', 'tiff'], true)) {
            $pages = $this->waitingPages(max(1, (int) $inspection['page_count']));
            $engine = 'browser';
        } elseif (in_array($extension, ['tif', 'tiff'], true)) {
            [$pages, $engine] = $this->ocrTiff($path, $language, $inspection['page_count']);
        } else {
            $text = $this->text->extract($path, $extension);
            $pages[] = $this->page(1, $text, 'system', null, 'Tidak ada ekstraktor khusus.');
        }

        if ($pages === []) {
            $pages[] = $this->page(1, '', 'system', null, 'Tidak ada teks yang diekstrak.');
        }

        return [
            'pages' => $pages,
            'engine' => $engine,
            'text_kind' => $kind,
            'page_count' => max($inspection['page_count'], count($pages)),
        ];
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: string}
     */
    private function ocrPdf(string $path, string $language, int $pageCount): array
    {
        $images = $this->extractPdfJpegs($path);
        $pages = [];
        $engine = 'tesseract';
        if ($images !== []) {
            foreach ($images as $index => $image) {
                $result = $this->ocr->resolveEngine()->recognize($image, $language);
                $pages[] = $this->page($index + 1, (string) ($result['text'] ?? ''), 'ocr', $result['confidence'] ?? null, 'OCR halaman hasil pindaian.');
                $engine = (string) ($result['engine'] ?? $engine);
                @unlink($image);
            }

            return [$pages, $engine];
        }

        $engineImpl = $this->ocr->resolveEngine();
        if (method_exists($engineImpl, 'recognizePages')) {
            $recognized = $engineImpl->recognizePages($path, $language);
            $engine = $engineImpl->name();
            foreach ($recognized as $item) {
                $pages[] = $this->page((int) $item['page'], (string) $item['text'], 'ocr', $item['confidence'] ?? null, 'OCR PDF langsung.');
            }
            $hasText = false;
            foreach ($pages as $page) {
                if (trim((string) $page['text']) !== '') {
                    $hasText = true;
                    break;
                }
            }
            if ($hasText) {
                return [$pages, $engine];
            }
            $pages = [];
        } else {
            $result = $engineImpl->recognize($path, $language);
            $text = (string) ($result['text'] ?? '');
            $engine = (string) ($result['engine'] ?? 'ocr');
            if (trim($text) !== '') {
                $chunks = preg_split("/\f/", $text) ?: [$text];
                foreach ($chunks as $index => $chunk) {
                    $pages[] = $this->page($index + 1, trim($chunk), 'ocr', $result['confidence'] ?? null, 'OCR PDF langsung.');
                }

                return [$pages, $engine];
            }
        }

        for ($i = 1; $i <= max(1, $pageCount); $i++) {
            $pages[] = $this->page($i, '', 'ocr', null, 'Halaman pindaian tidak menghasilkan teks.');
        }

        return [$pages, $engine];
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: string}
     */
    private function ocrTiff(string $path, string $language, int $pageCount): array
    {
        $engineImpl = $this->ocr->resolveEngine();
        $engine = $engineImpl->name();
        $pages = [];
        if (method_exists($engineImpl, 'recognizePages')) {
            foreach ($engineImpl->recognizePages($path, $language) as $item) {
                $pages[] = $this->page((int) $item['page'], (string) $item['text'], 'ocr', $item['confidence'] ?? null, $pageCount > 1 ? 'OCR TIFF multipage.' : 'OCR TIFF.');
            }
        } else {
            $result = $engineImpl->recognize($path, $language);
            $pages[] = $this->page(1, (string) ($result['text'] ?? ''), 'ocr', $result['confidence'] ?? null, 'OCR TIFF.');
        }

        if ($pages === []) {
            $pages[] = $this->page(1, '', 'ocr', null, 'OCR TIFF tidak menghasilkan teks.');
        }

        if (count($pages) < $pageCount) {
            for ($i = count($pages) + 1; $i <= $pageCount; $i++) {
                $pages[] = $this->page($i, '', 'ocr', null, 'Halaman TIFF tambahan tidak menghasilkan teks OCR.');
            }
        }

        return [$pages, $engine];
    }

    /** @return list<string> */
    private function extractPdfJpegs(string $path): array
    {
        $binary = (string) file_get_contents($path);
        if ($binary === '') {
            return [];
        }
        $files = [];
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $binary, $matches) < 1) {
            return [];
        }
        foreach ($matches[1] as $stream) {
            $data = ltrim($stream, "\r\n");
            if (!str_starts_with($data, "\xFF\xD8")) {
                continue;
            }
            $tmp = storage_path('temporary/' . bin2hex(random_bytes(6)) . '.jpg');
            file_put_contents($tmp, $data);
            $files[] = $tmp;
        }

        return $files;
    }

    /** @return list<array<string, mixed>> */
    private function waitingPages(int $count): array
    {
        $pages = [];
        for ($i = 1; $i <= max(1, $count); $i++) {
            $pages[] = $this->waitingPage($i);
        }

        return $pages;
    }

    /** @return array<string, mixed> */
    private function waitingPage(int $number): array
    {
        return [
            'page_number' => $number,
            'text' => '',
            'source' => 'ocr',
            'confidence' => null,
            'quality_notes' => \App\Services\OCR\BrowserOcrService::WAITING_NOTE,
            'char_count' => 0,
        ];
    }

    /** @return array<string, mixed> */
    private function page(int $number, string $text, string $source, mixed $confidence, string $notes): array
    {
        $text = trim($text);

        return [
            'page_number' => $number,
            'text' => $text,
            'source' => $source,
            'confidence' => is_numeric($confidence) ? (float) $confidence : null,
            'quality_notes' => $text === '' ? 'Teks kosong atau kualitas rendah.' : $notes,
            'char_count' => mb_strlen($text),
        ];
    }
}
