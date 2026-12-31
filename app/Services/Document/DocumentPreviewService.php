<?php

declare(strict_types=1);

namespace App\Services\Document;

use App\Core\Request;
use App\Core\Response;
use App\Services\Storage\StorageService;

final class DocumentPreviewService
{
    public function __construct(
        private readonly DocumentService $documents = new DocumentService(),
        private readonly FormatInspector $inspector = new FormatInspector(),
        private readonly TextExtractor $extractor = new TextExtractor(),
        private readonly TiffRasterizer $tiff = new TiffRasterizer(),
        private readonly StorageService $storage = new StorageService()
    ) {
    }

    /**
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    public function describe(array $document): array
    {
        $extension = strtolower((string) ($document['extension'] ?? ''));
        $path = '';
        $missing = false;
        try {
            $path = $this->documents->originalPath((int) $document['id']);
            $missing = !is_file($path);
        } catch (\Throwable) {
            $missing = true;
        }

        $pages = max(1, (int) ($document['page_count'] ?? 1));
        if (!$missing) {
            $pages = max(1, $this->inspector->pageCount($path, $extension));
        }

        $kind = $this->kind($extension);
        $visual = in_array($kind, ['pdf', 'image', 'tiff', 'svg'], true) && !$missing;
        $limitation = $this->limitation($kind, $extension, $missing);
        $integrity = 'missing';
        if (!$missing) {
            $integrity = (string) ($this->inspector->inspect($path, $extension, (string) ($document['mime_type'] ?? ''))['integrity'] ?? 'ok');
        }
        if ($integrity === 'mismatch') {
            $visual = false;
            $kind = 'fallback';
            $limitation = 'Isi berkas tidak sesuai dengan format yang tercatat. Pratinjau visual dinonaktifkan.';
        }

        return [
            'kind' => $kind,
            'extension' => $extension,
            'pages' => $pages,
            'visual' => $visual,
            'missing' => $missing,
            'integrity' => $integrity,
            'limitation' => $limitation,
            'mime' => $missing ? 'application/octet-stream' : $this->safeMime($path, $extension, (string) ($document['mime_type'] ?? '')),
            'label' => strtoupper($extension !== '' ? $extension : 'berkas'),
        ];
    }

    /** @param array<string, mixed> $document */
    public function respond(array $document, Request $request): Response
    {
        $info = $this->describe($document);
        if (!empty($info['missing'])) {
            return Response::html($this->htmlPage('Berkas tidak ditemukan', '<p>Berkas dokumen tidak ditemukan di penyimpanan privat. Unggah ulang atau pulihkan dari cadangan.</p>'), 404);
        }

        $path = $this->documents->originalPath((int) $document['id']);
        $page = max(1, (int) $request->query('page', 1));
        $kind = (string) $info['kind'];

        if (($info['integrity'] ?? '') === 'mismatch') {
            return Response::html($this->htmlPage((string) $document['title'], '<p>' . e((string) $info['limitation']) . '</p>'), 415);
        }

        return match ($kind) {
            'pdf', 'image', 'svg' => $this->stream($path, (string) $info['mime'], (string) $document['original_filename'], $request),
            'tiff' => $this->tiffPage($document, $path, $page),
            'text' => Response::html($this->textHtml($path)),
            'csv' => Response::html($this->csvHtml($path)),
            'office' => Response::html($this->officeHtml($document, $path)),
            'gis' => Response::html($this->gisHtml($document, $path)),
            'cad' => Response::html($this->cadHtml($document, $path)),
            'model' => $this->stream($path, (string) $info['mime'], (string) $document['original_filename'], $request),
            default => Response::html($this->fallbackHtml($document, $path, $info)),
        };
    }

    public function stream(string $path, string $mime, string $filename, Request $request, string $disposition = 'inline'): Response
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \App\Core\Exceptions\HttpException(404, 'Berkas tidak ditemukan.');
        }

        $size = (int) filesize($path);
        $safeName = str_replace(['"', "\r", "\n"], '', $filename);
        $headers = [
            'Content-Type' => $mime,
            'Content-Disposition' => $disposition . '; filename="' . $safeName . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Accept-Ranges' => 'bytes',
            'X-Sendfile-Path' => $path,
        ];
        if (str_contains($mime, 'svg')) {
            $headers['Content-Security-Policy'] = "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'";
        }

        $range = (string) $request->header('Range', '');
        if ($range !== '' && preg_match('/bytes=(\d*)-(\d*)/', $range, $match) === 1) {
            $start = $match[1] === '' ? 0 : (int) $match[1];
            $end = $match[2] === '' ? $size - 1 : (int) $match[2];
            if ($start > $end || $start >= $size) {
                return new Response('', 416, [
                    'Content-Range' => 'bytes */' . $size,
                    'Accept-Ranges' => 'bytes',
                ]);
            }
            $end = min($end, $size - 1);
            $headers['Content-Range'] = 'bytes ' . $start . '-' . $end . '/' . $size;
            $headers['Content-Length'] = (string) ($end - $start + 1);
            $headers['X-Sendfile-Start'] = (string) $start;
            $headers['X-Sendfile-End'] = (string) $end;

            return new Response('', 206, $headers);
        }

        $headers['Content-Length'] = (string) $size;

        return new Response('', 200, $headers);
    }

    /** @param array<string, mixed> $document */
    private function tiffPage(array $document, string $path, int $page): Response
    {
        try {
            $pages = max(1, $this->tiff->pageCount($path));
            $page = min($page, $pages);
            $cacheName = (string) $document['uuid'] . '-tiff-p' . $page . '.png';
            $cache = $this->storage->absolutePath('previews', $cacheName);
            if (!is_file($cache) || filemtime($cache) < filemtime($path)) {
                $this->storage->put('previews', $cacheName, $this->tiff->renderPng($path, $page));
            }

            return new Response('', 200, [
                'Content-Type' => 'image/png',
                'Content-Length' => (string) filesize($cache),
                'Content-Disposition' => 'inline; filename="preview.png"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
                'X-Sendfile-Path' => $cache,
            ]);
        } catch (\Throwable $exception) {
            $pages = (new DocumentProcessingService())->pageRows((int) $document['id']);
            $body = '<p>' . e($exception->getMessage()) . '</p>';
            $body .= '<p>Pratinjau visual TIFF tidak tersedia untuk berkas ini. Teks hasil OCR ditampilkan di bawah.</p>';
            foreach ($pages as $row) {
                $body .= '<h2>Halaman ' . (int) $row['page_number'] . '</h2><pre>' . e((string) $row['text']) . '</pre>';
            }

            return Response::html($this->htmlPage((string) $document['title'], $body));
        }
    }

    private function textHtml(string $path): string
    {
        $raw = (string) file_get_contents($path, false, null, 0, 400000);

        return $this->htmlPage('Teks', '<pre>' . e($raw) . '</pre>');
    }

    private function csvHtml(string $path): string
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return $this->htmlPage('CSV', '<p>Berkas CSV tidak dapat dibaca.</p>');
        }
        $rows = [];
        while (($row = fgetcsv($handle)) !== false && count($rows) < 300) {
            $rows[] = $row;
        }
        fclose($handle);
        if ($rows === []) {
            return $this->htmlPage('CSV', '<p>Berkas CSV kosong.</p>');
        }
        $html = '<table>';
        foreach ($rows as $index => $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $tag = $index === 0 ? 'th' : 'td';
                $html .= '<' . $tag . '>' . e((string) $cell) . '</' . $tag . '>';
            }
            $html .= '</tr>';
        }
        $html .= '</table>';

        return $this->htmlPage('CSV', $html);
    }

    /** @param array<string, mixed> $document */
    private function officeHtml(array $document, string $path): string
    {
        $extension = strtolower((string) $document['extension']);
        $pages = $this->extractor->extractPages($path, $extension);
        $body = '<p class="note">Pratinjau ini menampilkan isi yang diekstrak. Tata letak asli aplikasi Office tidak direplikasi di hosting bersama.</p>';
        if ($extension === 'xlsx') {
            $body .= $this->xlsxTables($path);
        }
        foreach ($pages as $page) {
            $label = $extension === 'pptx' ? 'Slide' : ($extension === 'xlsx' ? 'Lembar' : 'Bagian');
            $body .= '<h2>' . $label . ' ' . (int) $page['page'] . '</h2><pre>' . e((string) $page['text']) . '</pre>';
        }
        if ($pages === [] || trim(implode('', array_column($pages, 'text'))) === '') {
            $body .= '<p>Teks tidak dapat diekstrak. Unduh berkas asli untuk membukanya di aplikasi Office.</p>';
        }

        return $this->htmlPage((string) $document['title'], $body);
    }

    private function xlsxTables(string $path): string
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return '';
        }
        $shared = [];
        $sharedXml = (string) $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== '' && preg_match_all('/<si\b[^>]*>(.*?)<\/si>/s', $sharedXml, $items) > 0) {
            foreach ($items[1] as $item) {
                $shared[] = trim(html_entity_decode(strip_tags($item), ENT_QUOTES | ENT_XML1, 'UTF-8'));
            }
        }
        $html = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/sheet(\d+)\.xml$#', $name, $match) !== 1) {
                continue;
            }
            $xml = (string) $zip->getFromIndex($i);
            $html .= '<h2>Tabel lembar ' . (int) $match[1] . '</h2><table>';
            if (preg_match_all('/<row\b[^>]*>(.*?)<\/row>/s', $xml, $rows) > 0) {
                foreach (array_slice($rows[1], 0, 80) as $rowXml) {
                    $html .= '<tr>';
                    if (preg_match_all('/<c\b([^>]*)>(.*?)<\/c>/s', $rowXml, $cells, PREG_SET_ORDER) > 0) {
                        foreach ($cells as $cell) {
                            $value = '';
                            if (preg_match('/<v>(.*?)<\/v>/s', $cell[2], $v) === 1) {
                                $value = $v[1];
                                if (str_contains($cell[1], 't="s"')) {
                                    $value = $shared[(int) $value] ?? $value;
                                }
                            } elseif (preg_match('/<t[^>]*>(.*?)<\/t>/s', $cell[2], $t) === 1) {
                                $value = $t[1];
                            }
                            $html .= '<td>' . e(html_entity_decode($value, ENT_QUOTES | ENT_XML1, 'UTF-8')) . '</td>';
                        }
                    }
                    $html .= '</tr>';
                }
            }
            $html .= '</table>';
        }
        $zip->close();

        return $html;
    }

    /** @param array<string, mixed> $document */
    private function gisHtml(array $document, string $path): string
    {
        $extension = strtolower((string) $document['extension']);
        $raw = (string) file_get_contents($path, false, null, 0, 400000);
        $points = $extension === 'geojson' ? $this->geojsonPoints($raw) : $this->kmlPoints($raw);
        $svg = $this->pointsSvg($points);
        $body = '<p class="note">Peta skematik dari koordinat berkas. Ini bukan peta dasar geografis lengkap.</p>' . $svg;
        $body .= '<h2>Isi berkas</h2><pre>' . e(mb_substr($raw, 0, 20000)) . '</pre>';

        return $this->htmlPage((string) $document['title'], $body);
    }

    /** @param array<string, mixed> $document */
    private function cadHtml(array $document, string $path): string
    {
        $raw = (string) file_get_contents($path, false, null, 0, 400000);
        $svg = $this->dxfSvg($raw);
        $body = '<p class="note">Pratinjau DXF menampilkan garis, polyline, dan lingkaran yang dapat diurai. Entitas lain mungkin tidak tergambar.</p>';
        $body .= $svg !== '' ? $svg : '<p>Tidak ada geometri sederhana yang dapat digambar. Isi teks DXF ditampilkan di bawah.</p>';
        $body .= '<pre>' . e(mb_substr($raw, 0, 12000)) . '</pre>';

        return $this->htmlPage((string) $document['title'], $body);
    }

    /**
     * @param array<string, mixed> $document
     * @param array<string, mixed> $info
     */
    private function fallbackHtml(array $document, string $path, array $info): string
    {
        $extension = strtolower((string) $document['extension']);
        $pages = (new DocumentProcessingService())->pageRows((int) $document['id']);
        $body = '<p>' . e((string) $info['limitation']) . '</p>';
        if (in_array($extension, ['ifc', 'stl', 'obj', 'gltf'], true)) {
            $body .= '<pre>' . e(mb_substr((string) file_get_contents($path, false, null, 0, 8000), 0, 8000)) . '</pre>';
        }
        if ($extension === 'shp') {
            $meta = (new \App\Services\Technical\TechnicalDocumentService())->find((int) $document['id']);
            $body .= '<pre>' . e((string) ($meta['properties_json'] ?? '{}')) . '</pre>';
        }
        if ($pages !== []) {
            $body .= '<h2>Teks yang tersimpan</h2>';
            foreach ($pages as $page) {
                $body .= '<h3>Halaman ' . (int) $page['page_number'] . '</h3><pre>' . e((string) $page['text']) . '</pre>';
            }
        }
        $body .= '<p>Berkas asli tetap dapat diunduh.</p>';

        return $this->htmlPage((string) $document['title'], $body);
    }

    private function kind(string $extension): string
    {
        return match ($extension) {
            'pdf' => 'pdf',
            'jpg', 'jpeg', 'png', 'webp', 'gif' => 'image',
            'tif', 'tiff' => 'tiff',
            'svg' => 'svg',
            'txt' => 'text',
            'csv' => 'csv',
            'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx' => 'office',
            'geojson', 'kml' => 'gis',
            'dxf' => 'cad',
            'stl', 'obj' => 'model',
            default => 'fallback',
        };
    }

    private function limitation(string $kind, string $extension, bool $missing): string
    {
        if ($missing) {
            return 'Berkas asli tidak ditemukan di penyimpanan.';
        }

        return match ($kind) {
            'pdf' => 'PDF ditampilkan per halaman. Gunakan navigasi, zoom, dan pencarian teks bila tersedia.',
            'image' => 'Gambar ditampilkan dari berkas asli.',
            'tiff' => 'TIFF multipage dirender per halaman menjadi gambar pratinjau.',
            'svg' => 'SVG ditampilkan sebagai gambar.',
            'text' => 'Teks ditampilkan apa adanya.',
            'csv' => 'CSV ditampilkan sebagai tabel.',
            'office' => 'Dokumen Office ditampilkan dari hasil ekstraksi isi, bukan renderer Microsoft Office.',
            'gis' => 'Geometri digambar sebagai skema koordinat. Peta dasar pihak ketiga tidak digunakan.',
            'cad' => 'DXF ASCII dapat digambar sebagian. DWG/DGN tidak memiliki renderer native.',
            'model' => 'Model 3D sederhana dapat diputar di penampil lokal jika geometri dapat diurai.',
            default => match ($extension) {
                'ifc' => 'IFC menampilkan header dan metadata. Penampil BIM penuh tidak tersedia di hosting bersama.',
                'shp' => 'Shapefile menampilkan header spasial. Geometri lengkap memerlukan berkas pendamping yang belum diurai.',
                'gltf', 'glb' => 'glTF/GLB disimpan utuh. Penampil 3D penuh belum tersedia; unduh untuk membuka di aplikasi eksternal.',
                'dwg', 'dgn', 'rvt', 'step', 'psd', 'ai', 'cdr', 'kmz', 'gpkg', 'gdb', 'xcf', 'eps' => 'Format ini dapat disimpan dan diunduh. Pratinjau visual belum didukung.',
                default => 'Format ini belum memiliki pratinjau visual. Berkas dapat diunduh.',
            },
        };
    }

    private function safeMime(string $path, string $extension, string $stored): string
    {
        $detected = is_file($path) ? ((new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '') : '';
        $map = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            'tif' => 'image/tiff',
            'tiff' => 'image/tiff',
            'txt' => 'text/plain; charset=UTF-8',
            'csv' => 'text/csv; charset=UTF-8',
            'json' => 'application/json',
            'geojson' => 'application/geo+json',
            'stl' => 'model/stl',
            'obj' => 'text/plain; charset=UTF-8',
        ];
        if (isset($map[$extension])) {
            return $map[$extension];
        }
        if ($detected !== '' && !in_array($detected, ['text/html', 'application/javascript', 'text/javascript'], true)) {
            return $detected;
        }

        return $stored !== '' ? $stored : 'application/octet-stream';
    }

    private function htmlPage(string $title, string $body): string
    {
        return '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . e($title) . '</title>'
            . '<style>html,body{margin:0;background:#fff;color:#0F172A;font:14px/1.55 Inter,Segoe UI,sans-serif}'
            . 'body{padding:16px}pre{white-space:pre-wrap;word-break:break-word;background:#F8FAFC;padding:12px;border:1px solid #E2E8F0}'
            . 'table{border-collapse:collapse;width:100%;margin:12px 0}th,td{border:1px solid #E2E8F0;padding:6px 8px;text-align:left;font-size:13px}'
            . 'th{background:#F1F5F9}.note{color:#475569}svg{max-width:100%;height:auto;background:#F8FAFC;border:1px solid #E2E8F0}</style>'
            . '</head><body>' . $body . '</body></html>';
    }

    /** @return list<array{0: float, 1: float}> */
    private function geojsonPoints(string $raw): array
    {
        $json = json_decode($raw, true);
        $points = [];
        $walk = function (mixed $node) use (&$walk, &$points): void {
            if (!is_array($node)) {
                return;
            }
            if (isset($node[0], $node[1]) && is_numeric($node[0]) && is_numeric($node[1]) && !is_array($node[0])) {
                $points[] = [(float) $node[0], (float) $node[1]];
                return;
            }
            foreach ($node as $child) {
                $walk($child);
            }
        };
        if (is_array($json)) {
            $walk($json['coordinates'] ?? $json['geometry']['coordinates'] ?? $json);
            foreach (($json['features'] ?? []) as $feature) {
                $walk($feature['geometry']['coordinates'] ?? []);
            }
        }

        return $points;
    }

    /** @return list<array{0: float, 1: float}> */
    private function kmlPoints(string $raw): array
    {
        $points = [];
        if (preg_match_all('/<coordinates>(.*?)<\/coordinates>/s', $raw, $matches) > 0) {
            foreach ($matches[1] as $block) {
                foreach (preg_split('/\s+/', trim($block)) ?: [] as $pair) {
                    $parts = explode(',', $pair);
                    if (isset($parts[0], $parts[1]) && is_numeric($parts[0]) && is_numeric($parts[1])) {
                        $points[] = [(float) $parts[0], (float) $parts[1]];
                    }
                }
            }
        }

        return $points;
    }

    /** @param list<array{0: float, 1: float}> $points */
    private function pointsSvg(array $points): string
    {
        if ($points === []) {
            return '<p>Koordinat tidak ditemukan.</p>';
        }
        $xs = array_column($points, 0);
        $ys = array_column($points, 1);
        $minX = min($xs);
        $maxX = max($xs);
        $minY = min($ys);
        $maxY = max($ys);
        $spanX = max(0.000001, $maxX - $minX);
        $spanY = max(0.000001, $maxY - $minY);
        $mapped = [];
        foreach ($points as $point) {
            $x = 20 + (($point[0] - $minX) / $spanX) * 560;
            $y = 280 - (($point[1] - $minY) / $spanY) * 240;
            $mapped[] = round($x, 1) . ',' . round($y, 1);
        }
        $polyline = implode(' ', $mapped);

        return '<svg viewBox="0 0 600 300" role="img" aria-label="Skema koordinat">'
            . '<polyline fill="none" stroke="#1D4ED8" stroke-width="2" points="' . e($polyline) . '"></polyline>'
            . '</svg><p class="note">' . count($points) . ' titik · bujur ' . e((string) $minX) . '–' . e((string) $maxX)
            . ' · lintang ' . e((string) $minY) . '–' . e((string) $maxY) . '</p>';
    }

    private function dxfSvg(string $raw): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $raw) ?: [];
        $entities = [];
        $count = count($lines);
        for ($i = 0; $i < $count - 1; $i++) {
            if (trim($lines[$i]) !== '0') {
                continue;
            }
            $type = strtoupper(trim($lines[$i + 1] ?? ''));
            if (!in_array($type, ['LINE', 'CIRCLE', 'LWPOLYLINE'], true)) {
                continue;
            }
            $entity = ['type' => $type, 'pts' => []];
            for ($j = $i + 2; $j < $count - 1; $j += 2) {
                $code = trim($lines[$j]);
                $value = trim($lines[$j + 1] ?? '');
                if ($code === '0') {
                    break;
                }
                if ($code === '10') {
                    $entity['x1'] = (float) $value;
                    $entity['pts'][] = [(float) $value, $entity['pts'][count($entity['pts']) - 1][1] ?? 0];
                }
                if ($code === '20') {
                    $entity['y1'] = (float) $value;
                    if ($entity['pts'] !== []) {
                        $entity['pts'][count($entity['pts']) - 1][1] = (float) $value;
                    }
                }
                if ($code === '11') {
                    $entity['x2'] = (float) $value;
                }
                if ($code === '21') {
                    $entity['y2'] = (float) $value;
                }
                if ($code === '40') {
                    $entity['r'] = (float) $value;
                }
            }
            $entities[] = $entity;
        }
        if ($entities === []) {
            return '';
        }

        $xs = [];
        $ys = [];
        foreach ($entities as $entity) {
            foreach (['x1', 'x2'] as $key) {
                if (isset($entity[$key])) {
                    $xs[] = (float) $entity[$key];
                }
            }
            foreach (['y1', 'y2'] as $key) {
                if (isset($entity[$key])) {
                    $ys[] = (float) $entity[$key];
                }
            }
            foreach ($entity['pts'] as $point) {
                $xs[] = (float) $point[0];
                $ys[] = (float) $point[1];
            }
            if (($entity['type'] ?? '') === 'CIRCLE' && isset($entity['x1'], $entity['y1'], $entity['r'])) {
                $xs[] = (float) $entity['x1'] - (float) $entity['r'];
                $xs[] = (float) $entity['x1'] + (float) $entity['r'];
                $ys[] = (float) $entity['y1'] - (float) $entity['r'];
                $ys[] = (float) $entity['y1'] + (float) $entity['r'];
            }
        }
        if ($xs === [] || $ys === []) {
            return '';
        }
        $minX = min($xs);
        $maxX = max($xs);
        $minY = min($ys);
        $maxY = max($ys);
        $spanX = max(0.000001, $maxX - $minX);
        $spanY = max(0.000001, $maxY - $minY);
        $mapX = static fn (float $x): float => 20 + (($x - $minX) / $spanX) * 560;
        $mapY = static fn (float $y): float => 340 - (($y - $minY) / $spanY) * 300;
        $svg = '<svg viewBox="0 0 600 360" role="img" aria-label="Skema DXF"><rect width="600" height="360" fill="#F8FAFC"></rect>';
        foreach ($entities as $entity) {
            if (($entity['type'] ?? '') === 'LINE' && isset($entity['x1'], $entity['y1'], $entity['x2'], $entity['y2'])) {
                $svg .= '<line x1="' . round($mapX((float) $entity['x1']), 1) . '" y1="' . round($mapY((float) $entity['y1']), 1)
                    . '" x2="' . round($mapX((float) $entity['x2']), 1) . '" y2="' . round($mapY((float) $entity['y2']), 1)
                    . '" stroke="#1D4ED8" stroke-width="1.5"></line>';
            }
            if (($entity['type'] ?? '') === 'CIRCLE' && isset($entity['x1'], $entity['y1'], $entity['r'])) {
                $rx = abs($mapX((float) $entity['x1'] + (float) $entity['r']) - $mapX((float) $entity['x1']));
                $ry = abs($mapY((float) $entity['y1'] + (float) $entity['r']) - $mapY((float) $entity['y1']));
                $svg .= '<ellipse cx="' . round($mapX((float) $entity['x1']), 1) . '" cy="' . round($mapY((float) $entity['y1']), 1)
                    . '" rx="' . round(max(1, $rx), 1) . '" ry="' . round(max(1, $ry), 1)
                    . '" fill="none" stroke="#1D4ED8" stroke-width="1.5"></ellipse>';
            }
            if (($entity['type'] ?? '') === 'LWPOLYLINE' && ($entity['pts'] ?? []) !== []) {
                $pts = [];
                foreach ($entity['pts'] as $point) {
                    $pts[] = round($mapX((float) $point[0]), 1) . ',' . round($mapY((float) $point[1]), 1);
                }
                $svg .= '<polyline fill="none" stroke="#1D4ED8" stroke-width="1.5" points="' . e(implode(' ', $pts)) . '"></polyline>';
            }
        }
        $svg .= '</svg>';

        return $svg;
    }
}
