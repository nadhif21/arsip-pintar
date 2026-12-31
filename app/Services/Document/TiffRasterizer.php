<?php

declare(strict_types=1);

namespace App\Services\Document;

use RuntimeException;

/**
 * Rasterisasi TIFF ke PNG memakai GD, tanpa Imagick.
 * Mendukung TIFF uncompressed RGB/grayscale dan strip JPEG.
 */
final class TiffRasterizer
{
    public function pageCount(string $path): int
    {
        return count($this->directories($path));
    }

    public function renderPng(string $path, int $page = 1): string
    {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng')) {
            throw new RuntimeException('Ekstensi GD tidak tersedia untuk pratinjau TIFF.');
        }

        $directories = $this->directories($path);
        $index = max(1, $page) - 1;
        if (!isset($directories[$index])) {
            throw new RuntimeException('Halaman TIFF tidak ditemukan.');
        }

        $ifd = $directories[$index];
        $compression = (int) ($ifd['compression'] ?? 1);
        $image = $compression === 7
            ? $this->fromJpegStrips($path, $ifd)
            : $this->fromUncompressed($path, $ifd);

        if ($image === false) {
            throw new RuntimeException('Halaman TIFF tidak dapat dirender.');
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        if ($png === '') {
            throw new RuntimeException('Gagal menulis pratinjau TIFF.');
        }

        return $png;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function directories(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Berkas TIFF tidak dapat dibaca.');
        }

        $header = (string) fread($handle, 8);
        if (strlen($header) < 8 || !in_array(substr($header, 0, 2), ['II', 'MM'], true)) {
            fclose($handle);
            throw new RuntimeException('Header TIFF tidak valid.');
        }

        $little = substr($header, 0, 2) === 'II';
        $offset = $this->u32(substr($header, 4, 4), $little);
        $pages = [];
        $guard = 0;
        while ($offset > 0 && $guard < 200) {
            $guard++;
            $pages[] = $this->readIfd($handle, $offset, $little);
            $offset = (int) ($pages[array_key_last($pages)]['next'] ?? 0);
        }
        fclose($handle);

        return $pages;
    }

    /**
     * @param resource $handle
     * @return array<string, mixed>
     */
    private function readIfd($handle, int $offset, bool $little): array
    {
        if (fseek($handle, $offset) !== 0) {
            throw new RuntimeException('Direktori TIFF tidak valid.');
        }
        $count = $this->u16((string) fread($handle, 2), $little);
        $tags = [];
        for ($i = 0; $i < $count; $i++) {
            $entry = (string) fread($handle, 12);
            if (strlen($entry) < 12) {
                break;
            }
            $tag = $this->u16(substr($entry, 0, 2), $little);
            $type = $this->u16(substr($entry, 2, 2), $little);
            $n = $this->u32(substr($entry, 4, 4), $little);
            $raw = substr($entry, 8, 4);
            $tags[$tag] = $this->readValues($handle, $type, $n, $raw, $little);
        }
        $next = $this->u32((string) fread($handle, 4), $little);

        return [
            'width' => (int) ($tags[256][0] ?? 0),
            'height' => (int) ($tags[257][0] ?? 0),
            'bits' => $tags[258] ?? [1],
            'compression' => (int) ($tags[259][0] ?? 1),
            'photometric' => (int) ($tags[262][0] ?? 1),
            'strips' => $tags[273] ?? [],
            'samples' => (int) ($tags[277][0] ?? 1),
            'rows_per_strip' => (int) ($tags[278][0] ?? ($tags[257][0] ?? 0)),
            'counts' => $tags[279] ?? [],
            'planar' => (int) ($tags[284][0] ?? 1),
            'little' => $little,
            'next' => $next,
        ];
    }

    /**
     * @param resource $handle
     * @return list<int>
     */
    private function readValues($handle, int $type, int $count, string $raw, bool $little): array
    {
        $size = match ($type) {
            1, 2, 6, 7 => 1,
            3, 8 => 2,
            4, 9 => 4,
            default => 0,
        };
        if ($size === 0 || $count <= 0) {
            return [];
        }
        $bytes = $size * $count;
        if ($bytes <= 4) {
            $data = substr($raw, 0, $bytes);
        } else {
            $offset = $this->u32($raw, $little);
            $current = ftell($handle);
            fseek($handle, $offset);
            $data = (string) fread($handle, $bytes);
            if ($current !== false) {
                fseek($handle, $current);
            }
        }

        $values = [];
        for ($i = 0; $i < $count; $i++) {
            $chunk = substr($data, $i * $size, $size);
            $values[] = match ($size) {
                1 => ord($chunk !== '' ? $chunk : "\0"),
                2 => $this->u16($chunk, $little),
                default => $this->u32($chunk, $little),
            };
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $ifd
     * @return \GdImage|false
     */
    private function fromJpegStrips(string $path, array $ifd): mixed
    {
        $strips = $ifd['strips'] ?? [];
        $counts = $ifd['counts'] ?? [];
        if ($strips === [] || $counts === []) {
            return false;
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        fseek($handle, (int) $strips[0]);
        $jpeg = (string) fread($handle, (int) $counts[0]);
        fclose($handle);
        if (!str_starts_with($jpeg, "\xFF\xD8")) {
            return false;
        }

        return @imagecreatefromstring($jpeg);
    }

    /**
     * @param array<string, mixed> $ifd
     * @return \GdImage|false
     */
    private function fromUncompressed(string $path, array $ifd): mixed
    {
        $width = (int) $ifd['width'];
        $height = (int) $ifd['height'];
        $samples = max(1, (int) $ifd['samples']);
        $bits = (int) (($ifd['bits'][0] ?? 8));
        $compression = (int) $ifd['compression'];
        if ($width < 1 || $height < 1 || $width > 8000 || $height > 8000) {
            throw new RuntimeException('Ukuran halaman TIFF di luar batas pratinjau.');
        }
        if ($compression !== 1 || $bits !== 8 || !in_array($samples, [1, 3, 4], true) || (int) $ifd['planar'] !== 1) {
            throw new RuntimeException('Jenis TIFF ini belum dapat dirender secara native.');
        }

        $raw = $this->readStrips($path, $ifd);
        $expected = $width * $height * $samples;
        if (strlen($raw) < $expected) {
            throw new RuntimeException('Data piksel TIFF tidak lengkap.');
        }

        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            return false;
        }
        $photometric = (int) $ifd['photometric'];
        $offset = 0;
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if ($samples === 1) {
                    $gray = ord($raw[$offset]);
                    if ($photometric === 0) {
                        $gray = 255 - $gray;
                    }
                    $color = imagecolorallocate($image, $gray, $gray, $gray);
                    $offset++;
                } else {
                    $r = ord($raw[$offset]);
                    $g = ord($raw[$offset + 1]);
                    $b = ord($raw[$offset + 2]);
                    $color = imagecolorallocate($image, $r, $g, $b);
                    $offset += $samples;
                }
                imagesetpixel($image, $x, $y, $color === false ? 0 : $color);
            }
        }

        return $image;
    }

    /** @param array<string, mixed> $ifd */
    private function readStrips(string $path, array $ifd): string
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Berkas TIFF tidak dapat dibaca.');
        }
        $data = '';
        foreach ($ifd['strips'] as $index => $offset) {
            $count = (int) ($ifd['counts'][$index] ?? 0);
            if ($count <= 0) {
                continue;
            }
            fseek($handle, (int) $offset);
            $data .= (string) fread($handle, $count);
        }
        fclose($handle);

        return $data;
    }

    private function u16(string $bytes, bool $little): int
    {
        $unpacked = unpack($little ? 'v' : 'n', str_pad($bytes, 2, "\0"));

        return (int) ($unpacked[1] ?? 0);
    }

    private function u32(string $bytes, bool $little): int
    {
        $unpacked = unpack($little ? 'V' : 'N', str_pad($bytes, 4, "\0"));

        return (int) ($unpacked[1] ?? 0);
    }
}
