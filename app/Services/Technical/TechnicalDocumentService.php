<?php

declare(strict_types=1);

namespace App\Services\Technical;

use App\Core\Database;
use App\Services\Document\DocumentService;
use App\Services\Document\TextExtractor;

final class TechnicalDocumentService implements TechnicalDocumentServiceInterface
{
    public function analyze(int $documentId): array
    {
        $documents = new DocumentService();
        $document = $documents->find($documentId);
        if ($document === null) {
            throw new \RuntimeException('Dokumen teknis tidak ditemukan.');
        }
        $extension = strtolower((string) $document['extension']);
        $family = $this->family($extension);
        $capability = $this->capability($extension);
        $path = $documents->originalPath($documentId);
        $properties = [
            'filename' => $document['original_filename'],
            'size' => (int) $document['file_size'],
            'mime' => $document['mime_type'],
            'checksum' => $document['checksum_sha256'],
        ];
        $layers = [];
        $coordinates = [];

        if (in_array($extension, ['geojson', 'kml', 'svg', 'dxf', 'txt'], true)) {
            $text = (new TextExtractor())->extract($path, $extension);
            $properties['text_preview'] = mb_substr($text, 0, 2000);
            if ($extension === 'geojson') {
                $json = json_decode((string) file_get_contents($path), true);
                $coordinates = $this->geojsonCoordinates($json);
                $properties['feature_count'] = is_array($json['features'] ?? null) ? count($json['features']) : 0;
            }
            if ($extension === 'dxf') {
                $layers = $this->dxfLayers((string) file_get_contents($path));
            }
            if ($extension === 'svg') {
                $layers = $this->svgLayers((string) file_get_contents($path));
            }
        }

        if ($extension === 'ifc') {
            $properties = array_merge($properties, $this->ifcHeader($path));
        }
        if ($extension === 'shp') {
            $properties = array_merge($properties, $this->shapefileHeader($path));
        }

        if (in_array($extension, ['stl', 'obj'], true)) {
            $properties['lines'] = $this->countLines($path);
        }

        Database::connection()->prepare(
            'INSERT INTO technical_document_metadata (document_id, family, capability, format, properties_json, layers_json, coordinates_json, preview_status, extracted_at, created_at, updated_at)
             VALUES (:document_id, :family, :capability, :format, :properties_json, :layers_json, :coordinates_json, :preview_status, :extracted_at, :created_at, :updated_at)
             ON DUPLICATE KEY UPDATE family = VALUES(family), capability = VALUES(capability), properties_json = VALUES(properties_json), layers_json = VALUES(layers_json), coordinates_json = VALUES(coordinates_json), preview_status = VALUES(preview_status), extracted_at = VALUES(extracted_at), updated_at = VALUES(updated_at)'
        )->execute([
            'document_id' => $documentId,
            'family' => $family,
            'capability' => $capability,
            'format' => $extension,
            'properties_json' => json_encode($properties, JSON_UNESCAPED_UNICODE),
            'layers_json' => json_encode($layers, JSON_UNESCAPED_UNICODE),
            'coordinates_json' => json_encode($coordinates, JSON_UNESCAPED_UNICODE),
            'preview_status' => in_array($capability, ['native', 'preview_only'], true) ? 'ready' : 'conversion_required',
            'extracted_at' => date('Y-m-d H:i:s'),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->find($documentId) ?? [];
    }

    public function find(int $documentId): ?array
    {
        $statement = Database::connection()->prepare('SELECT * FROM technical_document_metadata WHERE document_id = :id');
        $statement->execute(['id' => $documentId]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    public function family(string $extension): string
    {
        return match ($extension) {
            'dwg', 'dxf', 'dgn' => 'cad',
            'ifc', 'ifczip', 'rvt' => 'bim',
            'shp', 'gpkg', 'gdb', 'geojson', 'kml', 'kmz', 'tif', 'tiff' => 'gis',
            'psd', 'ai', 'xcf', 'svg', 'eps', 'cdr' => 'layered',
            'obj', 'stl', 'step', 'gltf', 'glb' => '3d',
            default => 'other',
        };
    }

    public function capability(string $extension): string
    {
        return match ($extension) {
            'dxf', 'geojson', 'kml', 'svg', 'stl', 'obj', 'gltf', 'glb' => 'native',
            'pdf', 'png', 'jpg', 'jpeg' => 'preview_only',
            'ifc', 'shp', 'tif', 'tiff' => 'metadata_only',
            'dwg', 'dgn', 'rvt', 'psd', 'ai', 'cdr', 'step', 'kmz', 'ifczip' => 'storage_only',
            default => 'unsupported',
        };
    }

    /** @return list<string> */
    private function dxfLayers(string $contents): array
    {
        preg_match_all('/\n\s*8\n([^\n]+)/', $contents, $matches);

        return array_values(array_unique(array_map('trim', $matches[1] ?? [])));
    }

    /** @return list<string> */
    private function svgLayers(string $contents): array
    {
        preg_match_all('/<(g|layer)[^>]*(id|inkscape:label)="([^"]+)"/i', $contents, $matches);

        return array_values(array_unique($matches[3] ?? []));
    }

    private function geojsonCoordinates(?array $json): array
    {
        if (!is_array($json)) {
            return [];
        }
        $coords = [];
        foreach (($json['features'] ?? []) as $feature) {
            if (isset($feature['geometry']['coordinates'])) {
                $coords[] = $feature['geometry']['coordinates'];
            }
            if (count($coords) >= 20) {
                break;
            }
        }

        return $coords;
    }

    /** @return array<string, mixed> */
    private function ifcHeader(string $path): array
    {
        $head = (string) file_get_contents($path, false, null, 0, 8000);
        $info = ['integrity' => str_contains($head, 'ISO-10303-21') ? 'ok' : 'mismatch'];
        if (preg_match("/FILE_SCHEMA\\s*\\(\\s*\\('([^']+)'/", $head, $schema) === 1) {
            $info['schema'] = $schema[1];
        }
        if (preg_match("/FILE_NAME\\s*\\(\\s*'([^']*)'/", $head, $name) === 1) {
            $info['file_name'] = $name[1];
        }
        if (preg_match("/FILE_DESCRIPTION\\s*\\(\\s*\\('([^']*)'/", $head, $description) === 1) {
            $info['description'] = $description[1];
        }
        $info['text_preview'] = mb_substr($head, 0, 1500);

        return $info;
    }

    /** @return array<string, mixed> */
    private function shapefileHeader(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return ['integrity' => 'unreadable'];
        }
        $bytes = (string) fread($handle, 100);
        fclose($handle);
        if (strlen($bytes) < 100) {
            return ['integrity' => 'incomplete'];
        }
        $fileCode = unpack('N', substr($bytes, 0, 4));
        $version = unpack('V', substr($bytes, 28, 4));
        $shapeType = unpack('V', substr($bytes, 32, 4));
        $bbox = unpack('e4', substr($bytes, 36, 32));

        return [
            'integrity' => ((int) ($fileCode[1] ?? 0) === 9994) ? 'ok' : 'mismatch',
            'version' => (int) ($version[1] ?? 0),
            'shape_type' => (int) ($shapeType[1] ?? 0),
            'bbox' => [
                'xmin' => $bbox[1] ?? null,
                'ymin' => $bbox[2] ?? null,
                'xmax' => $bbox[3] ?? null,
                'ymax' => $bbox[4] ?? null,
            ],
        ];
    }

    private function countLines(string $path): int
    {
        $count = 0;
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return 0;
        }
        while (!feof($handle)) {
            fgets($handle);
            $count++;
            if ($count > 100000) {
                break;
            }
        }
        fclose($handle);

        return $count;
    }
}
