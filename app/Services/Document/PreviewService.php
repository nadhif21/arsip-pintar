<?php

declare(strict_types=1);

namespace App\Services\Document;

use App\Services\Storage\StorageService;

final class PreviewService
{
    public function generate(int $documentId): void
    {
        $documents = new DocumentService();
        $document = $documents->find($documentId);
        if ($document === null) {
            return;
        }

        $source = $documents->originalPath($documentId);
        $extension = strtolower((string) $document['extension']);
        $storage = new StorageService();

        if (in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) && function_exists('imagecreatetruecolor')) {
            $this->thumbnail($source, $storage->absolutePath('thumbnails', $document['uuid'] . '.jpg'), $extension);
        }

        if (in_array($extension, ['txt', 'csv', 'svg'], true)) {
            $storage->put('previews', $document['uuid'] . '.txt', mb_substr((string) file_get_contents($source), 0, 20000));
        }

        if (in_array($extension, ['tif', 'tiff'], true)) {
            try {
                $png = (new TiffRasterizer())->renderPng($source, 1);
                $storage->put('previews', $document['uuid'] . '-tiff-p1.png', $png);
            } catch (\Throwable) {
                return;
            }
        }
    }

    private function thumbnail(string $source, string $target, string $extension): void
    {
        $image = match ($extension) {
            'png' => @imagecreatefrompng($source),
            'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false,
            'gif' => @imagecreatefromgif($source),
            default => @imagecreatefromjpeg($source),
        };
        if ($image === false) {
            return;
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $targetWidth = 240;
        $targetHeight = (int) max(1, round($height * ($targetWidth / max(1, $width))));
        $thumb = imagecreatetruecolor($targetWidth, $targetHeight);
        imagecopyresampled($thumb, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        imagejpeg($thumb, $target, 82);
        imagedestroy($thumb);
        imagedestroy($image);
    }
}
