<?php

declare(strict_types=1);

namespace App\Services\Document;

/**
 * Ekstraksi teks PDF tanpa binary eksternal.
 * Dipakai saat pdftotext atau exec tidak tersedia di hosting.
 */
final class PdfTextExtractor
{
    /**
     * @return list<array{page: int, text: string}>
     */
    public function extractPages(string $path): array
    {
        $binary = @file_get_contents($path);
        if (!is_string($binary) || $binary === '') {
            return [['page' => 1, 'text' => '']];
        }

        $pages = [];
        foreach ($this->streams($binary) as $stream) {
            $decoded = $this->decode($stream['data'], $stream['dict']);
            if ($decoded === '' || $this->looksLikeImage($decoded, $stream['dict'])) {
                continue;
            }

            $text = $this->fromContent($decoded);
            if ($text === '') {
                continue;
            }

            $pages[] = ['page' => count($pages) + 1, 'text' => $text];
        }

        if ($pages === []) {
            $fallback = $this->fromContent($binary);
            return [['page' => 1, 'text' => $fallback]];
        }

        return $pages;
    }

    /**
     * @return list<array{dict: string, data: string}>
     */
    private function streams(string $pdf): array
    {
        $streams = [];
        $offset = 0;
        $length = strlen($pdf);

        while ($offset < $length && ($pos = strpos($pdf, 'stream', $offset)) !== false) {
            if ($pos >= 3 && substr($pdf, $pos - 3, 3) === 'end') {
                $offset = $pos + 6;
                continue;
            }

            $dictStart = strrpos(substr($pdf, 0, $pos), '<<');
            $dict = $dictStart === false ? '' : substr($pdf, $dictStart, $pos - $dictStart);
            $start = $pos + 6;
            if (($pdf[$start] ?? '') === "\r") {
                $start++;
            }
            if (($pdf[$start] ?? '') === "\n") {
                $start++;
            }

            $end = strpos($pdf, 'endstream', $start);
            if ($end === false) {
                break;
            }

            $data = substr($pdf, $start, $end - $start);
            $streams[] = [
                'dict' => $dict,
                'data' => rtrim($data, "\r\n"),
            ];
            $offset = $end + 9;
        }

        return $streams;
    }

    private function decode(string $data, string $dict): string
    {
        if ($data === '') {
            return '';
        }

        if (str_contains($dict, '/FlateDecode') || str_contains($dict, '/Fl')) {
            $decoded = @gzuncompress($data);
            if ($decoded === false) {
                $decoded = @gzinflate($data);
            }
            if ($decoded === false && strlen($data) > 2) {
                $decoded = @gzinflate(substr($data, 2));
            }

            return is_string($decoded) ? $decoded : '';
        }

        if (str_contains($dict, '/ASCIIHexDecode')) {
            $hex = preg_replace('/[^0-9A-Fa-f]/', '', $data) ?? '';
            $decoded = @hex2bin($hex);

            return is_string($decoded) ? $decoded : '';
        }

        return $data;
    }

    private function looksLikeImage(string $decoded, string $dict): bool
    {
        if (str_contains($dict, '/DCTDecode') || str_contains($dict, '/JPXDecode') || str_contains($dict, '/CCITTFaxDecode')) {
            return true;
        }

        return str_starts_with($decoded, "\xFF\xD8") || str_starts_with($decoded, "\x89PNG");
    }

    private function fromContent(string $content): string
    {
        if ($content === '' || (!str_contains($content, 'Tj') && !str_contains($content, 'TJ') && !str_contains($content, "'"))) {
            return '';
        }

        $parts = [];
        if (preg_match_all('/\[(.*?)\]\s*TJ/s', $content, $arrays) > 0) {
            foreach ($arrays[1] as $array) {
                $parts[] = $this->stringsFrom($array);
            }
        }

        if (preg_match_all('/(\((?:\\\\.|[^\\\\)])*\)|<[\da-fA-F\s]+>)\s*(?:Tj|\'|")/s', $content, $literals) > 0) {
            foreach ($literals[1] as $literal) {
                $parts[] = $this->decodePdfString($literal);
            }
        }

        $text = trim(preg_replace('/[ \t]+/', ' ', implode(' ', array_filter($parts))) ?? '');
        $text = trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);

        return mb_substr($text, 0, 200000);
    }

    private function stringsFrom(string $array): string
    {
        $parts = [];
        if (preg_match_all('/\((?:\\\\.|[^\\\\)])*\)|<[\da-fA-F\s]+>/s', $array, $matches) > 0) {
            foreach ($matches[0] as $literal) {
                $parts[] = $this->decodePdfString($literal);
            }
        }

        return implode('', $parts);
    }

    private function decodePdfString(string $literal): string
    {
        if (str_starts_with($literal, '<') && str_ends_with($literal, '>')) {
            $hex = preg_replace('/\s+/', '', substr($literal, 1, -1)) ?? '';
            if (strlen($hex) % 2 === 1) {
                $hex .= '0';
            }
            $binary = @hex2bin($hex);

            return is_string($binary) ? $this->normalizeEncoding($binary) : '';
        }

        $value = substr($literal, 1, -1);
        $value = preg_replace_callback('/\\\\([nrtbf()\\\\]|[0-7]{1,3})/', static function (array $match): string {
            return match ($match[1]) {
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'b' => "\x08",
                'f' => "\x0C",
                '(' => '(',
                ')' => ')',
                '\\' => '\\',
                default => chr(octdec($match[1])),
            };
        }, $value) ?? $value;

        return $this->normalizeEncoding($value);
    }

    private function normalizeEncoding(string $value): string
    {
        if (str_starts_with($value, "\xFE\xFF")) {
            $converted = @mb_convert_encoding(substr($value, 2), 'UTF-8', 'UTF-16BE');

            return is_string($converted) ? $converted : '';
        }

        if (!mb_check_encoding($value, 'UTF-8')) {
            $converted = @mb_convert_encoding($value, 'UTF-8', 'Windows-1252');

            return is_string($converted) ? $converted : $value;
        }

        return $value;
    }
}
