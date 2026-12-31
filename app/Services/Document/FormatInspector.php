<?php

declare(strict_types=1);

namespace App\Services\Document;

final class FormatInspector
{
    /**
     * @return array{
     *   extension: string,
     *   mime: string,
     *   size: int,
     *   checksum: string,
     *   page_count: int,
     *   text_kind: string,
     *   family: string,
     *   integrity: string
     * }
     */
    public function inspect(string $path, string $extension, string $mime = ''): array
    {
        $extension = strtolower($extension);
        $size = is_file($path) ? (int) filesize($path) : 0;
        $checksum = is_file($path) ? (hash_file('sha256', $path) ?: '') : '';
        $pageCount = $this->pageCount($path, $extension);
        $textKind = $this->textKind($path, $extension);
        $integrity = $this->integrity($path, $extension);

        return [
            'extension' => $extension,
            'mime' => $mime,
            'size' => $size,
            'checksum' => $checksum,
            'page_count' => $pageCount,
            'text_kind' => $textKind,
            'family' => $this->family($extension),
            'integrity' => $integrity,
        ];
    }

    public function pageCount(string $path, string $extension): int
    {
        $extension = strtolower($extension);
        if (!is_file($path)) {
            return 0;
        }

        return match ($extension) {
            'pdf' => $this->pdfPageCount($path),
            'tif', 'tiff' => $this->tiffPageCount($path),
            'pptx' => $this->zipCount($path, '#^ppt/slides/slide\d+\.xml$#'),
            'xlsx' => max(1, $this->zipCount($path, '#^xl/worksheets/sheet\d+\.xml$#')),
            'jpg', 'jpeg', 'png', 'webp', 'gif', 'svg' => 1,
            default => 1,
        };
    }

    public function textKind(string $path, string $extension): string
    {
        $extension = strtolower($extension);
        if (in_array($extension, ['jpg', 'jpeg', 'png', 'tif', 'tiff', 'webp'], true)) {
            return 'image';
        }
        if (in_array($extension, ['docx', 'xlsx', 'pptx', 'txt', 'csv'], true)) {
            return 'office';
        }
        if ($extension === 'pdf') {
            $text = (new TextExtractor())->extract($path, 'pdf');
            $chars = mb_strlen(trim($text));
            $pages = max(1, $this->pdfPageCount($path));

            return ($chars / $pages) >= 40 ? 'digital' : 'scan';
        }

        return 'other';
    }

    public function family(string $extension): string
    {
        $extension = strtolower($extension);

        return match (true) {
            in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'tif', 'tiff', 'webp', 'txt', 'csv'], true) => 'document',
            in_array($extension, ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx'], true) => 'office',
            in_array($extension, ['dwg', 'dxf', 'dgn'], true) => 'cad',
            in_array($extension, ['ifc', 'ifczip', 'rvt'], true) => 'bim',
            in_array($extension, ['shp', 'gpkg', 'gdb', 'geojson', 'kml', 'kmz'], true) => 'gis',
            in_array($extension, ['psd', 'ai', 'xcf', 'svg', 'eps', 'cdr'], true) => 'layered',
            in_array($extension, ['obj', 'stl', 'step', 'gltf', 'glb'], true) => '3d',
            default => 'other',
        };
    }

    private function integrity(string $path, string $extension): string
    {
        if (!is_file($path) || filesize($path) === 0) {
            return 'empty';
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return 'unreadable';
        }
        $head = (string) fread($handle, 8);
        fclose($handle);

        return match (strtolower($extension)) {
            'pdf' => str_starts_with($head, '%PDF') ? 'ok' : 'mismatch',
            'png' => str_starts_with($head, "\x89PNG") ? 'ok' : 'mismatch',
            'jpg', 'jpeg' => str_starts_with($head, "\xFF\xD8") ? 'ok' : 'mismatch',
            'tif', 'tiff' => in_array(substr($head, 0, 2), ['II', 'MM'], true) ? 'ok' : 'mismatch',
            'docx', 'xlsx', 'pptx', 'zip' => str_starts_with($head, 'PK') ? 'ok' : 'mismatch',
            default => 'ok',
        };
    }

    private function pdfPageCount(string $path): int
    {
        $binary = (string) file_get_contents($path);
        if ($binary === '') {
            return 1;
        }
        if (preg_match_all('/\/Type\s*\/Page(?!s)/', $binary, $matches) > 0) {
            return max(1, count($matches[0]));
        }

        return 1;
    }

    private function tiffPageCount(string $path): int
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return 1;
        }
        $header = fread($handle, 8);
        if ($header === false || strlen($header) < 8) {
            fclose($handle);

            return 1;
        }
        $endian = substr($header, 0, 2);
        $little = $endian === 'II';
        $offset = $this->readInt(substr($header, 4, 4), $little);
        $pages = 0;
        $guard = 0;
        while ($offset > 0 && $guard < 500) {
            $guard++;
            if (fseek($handle, $offset) !== 0) {
                break;
            }
            $countBytes = fread($handle, 2);
            if ($countBytes === false || strlen($countBytes) < 2) {
                break;
            }
            $entries = $this->readShort($countBytes, $little);
            fseek($handle, $entries * 12, SEEK_CUR);
            $next = fread($handle, 4);
            if ($next === false || strlen($next) < 4) {
                break;
            }
            $pages++;
            $offset = $this->readInt($next, $little);
        }
        fclose($handle);

        return max(1, $pages);
    }

    private function zipCount(string $path, string $pattern): int
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return 1;
        }
        $count = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (preg_match($pattern, (string) $zip->getNameIndex($i)) === 1) {
                $count++;
            }
        }
        $zip->close();

        return max(1, $count);
    }

    private function readShort(string $bytes, bool $little): int
    {
        $data = unpack($little ? 'v' : 'n', $bytes);

        return (int) ($data[1] ?? 0);
    }

    private function readInt(string $bytes, bool $little): int
    {
        $data = unpack($little ? 'V' : 'N', $bytes);

        return (int) ($data[1] ?? 0);
    }
}
