<?php

declare(strict_types=1);

namespace App\Services\Document;

final class TextExtractor
{
    public function extract(string $absolutePath, string $extension): string
    {
        $pages = $this->extractPages($absolutePath, $extension);
        $text = [];
        foreach ($pages as $page) {
            $text[] = (string) ($page['text'] ?? '');
        }

        return trim(implode("\n\n", $text));
    }

    /**
     * @return list<array{page: int, text: string}>
     */
    public function extractPages(string $absolutePath, string $extension): array
    {
        $extension = strtolower($extension);

        return match ($extension) {
            'txt', 'csv', 'svg', 'geojson', 'kml', 'dxf' => [['page' => 1, 'text' => $this->readText($absolutePath)]],
            'pdf' => $this->pdfPages($absolutePath),
            'docx' => [['page' => 1, 'text' => $this->fromDocx($absolutePath)]],
            'xlsx' => $this->xlsxPages($absolutePath),
            'pptx' => $this->pptxPages($absolutePath),
            default => [['page' => 1, 'text' => '']],
        };
    }

    public function pdfLooksScanned(string $path): bool
    {
        $text = $this->extract($path, 'pdf');

        return mb_strlen(trim($text)) < 40;
    }

    private function readText(string $path): string
    {
        $contents = @file_get_contents($path);

        return $contents === false ? '' : mb_substr($contents, 0, 200000);
    }

    /**
     * @return list<array{page: int, text: string}>
     */
    private function pdfPages(string $path): array
    {
        $pages = $this->pdfPagesFromBinary($path);
        if ($this->hasExtractedText($pages)) {
            return $pages;
        }

        return (new PdfTextExtractor())->extractPages($path);
    }

    /**
     * @return list<array{page: int, text: string}>
     */
    private function pdfPagesFromBinary(string $path): array
    {
        $binary = $this->pdftotextBinary();
        if ($binary === null || !shell_function_enabled('exec')) {
            return [['page' => 1, 'text' => '']];
        }

        $output = storage_path('temporary/' . bin2hex(random_bytes(6)) . '.txt');
        $command = sprintf('%s -layout -enc UTF-8 %s %s', escapeshellarg($binary), escapeshellarg($path), escapeshellarg($output));
        $unused = [];
        $code = 1;
        run_shell_command($command, $unused, $code);
        $text = is_file($output) ? (string) file_get_contents($output) : '';
        if (is_file($output)) {
            unlink($output);
        }
        if ($code !== 0 || trim($text) === '') {
            return [['page' => 1, 'text' => '']];
        }

        $chunks = preg_split("/\f/", $text) ?: [$text];
        $pages = [];
        foreach ($chunks as $chunk) {
            $trimmed = trim($chunk);
            if ($trimmed === '' && $pages !== []) {
                continue;
            }
            $pages[] = ['page' => count($pages) + 1, 'text' => $trimmed];
        }

        return $pages === [] ? [['page' => 1, 'text' => trim($text)]] : $pages;
    }

    /**
     * @param list<array{page: int, text: string}> $pages
     */
    private function hasExtractedText(array $pages): bool
    {
        foreach ($pages as $page) {
            if (trim((string) ($page['text'] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    private function fromDocx(string $path): string
    {
        return $this->fromZipXml($path, 'word/document.xml');
    }

    /**
     * @return list<array{page: int, text: string}>
     */
    private function xlsxPages(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return [['page' => 1, 'text' => '']];
        }
        $shared = $this->stripXml((string) $zip->getFromName('xl/sharedStrings.xml'));
        $pages = [];
        $sheet = 1;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/sheet(\d+)\.xml$#', $name, $match) === 1) {
                $pages[] = [
                    'page' => (int) $match[1],
                    'text' => trim($shared . "\n" . $this->stripXml((string) $zip->getFromIndex($i))),
                ];
                $sheet++;
            }
        }
        $zip->close();

        return $pages === [] ? [['page' => 1, 'text' => $shared]] : $pages;
    }

    /**
     * @return list<array{page: int, text: string}>
     */
    private function pptxPages(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return [['page' => 1, 'text' => '']];
        }
        $pages = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $name, $match) === 1) {
                $pages[] = [
                    'page' => (int) $match[1],
                    'text' => $this->stripXml((string) $zip->getFromIndex($i)),
                ];
            }
        }
        $zip->close();
        usort($pages, static fn (array $a, array $b): int => $a['page'] <=> $b['page']);

        return $pages === [] ? [['page' => 1, 'text' => '']] : $pages;
    }

    private function fromZipXml(string $path, string $entry): string
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return '';
        }
        $xml = $zip->getFromName($entry);
        $zip->close();

        return $xml === false ? '' : $this->stripXml($xml);
    }

    private function stripXml(string $xml): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['</w:p>', '</a:p>', '</si>', '</c>'], "\n", $xml)), ENT_QUOTES | ENT_XML1, 'UTF-8');

        return trim(preg_replace('/[ \t]+/', ' ', $text) ?? $text);
    }

    public function pdftotextBinary(): ?string
    {
        $candidates = [
            'F:\\apps\\laragon\\bin\\git\\mingw64\\bin\\pdftotext.exe',
            'pdftotext',
        ];
        if (!shell_function_enabled('exec')) {
            return null;
        }

        foreach ($candidates as $candidate) {
            if ($candidate === 'pdftotext' || is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
