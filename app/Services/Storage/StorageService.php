<?php

declare(strict_types=1);

namespace App\Services\Storage;

use App\Core\Config;
use App\Core\Exceptions\HttpException;
use RuntimeException;

/**
 * Penyimpanan privat di luar webroot publik.
 * Unduhan dokumen harus melalui controller berwenang, bukan URL langsung.
 */
final class StorageService
{
    public function diskPath(string $disk): string
    {
        $disks = Config::get('storage.disks', []);
        if (!is_array($disks) || !isset($disks[$disk])) {
            throw new RuntimeException('Disk penyimpanan tidak dikenal: ' . $disk);
        }

        $path = storage_path((string) $disks[$disk]);
        if (!is_dir($path) && !mkdir($path, (int) Config::get('storage.permissions', 0750), true) && !is_dir($path)) {
            throw new RuntimeException('Tidak dapat membuat direktori penyimpanan.');
        }

        return $path;
    }

    public function put(string $disk, string $relativePath, string $contents): string
    {
        $absolute = $this->resolve($disk, $relativePath);
        $directory = dirname($absolute);
        if (!is_dir($directory)) {
            mkdir($directory, (int) Config::get('storage.permissions', 0750), true);
        }

        if (file_put_contents($absolute, $contents, LOCK_EX) === false) {
            throw new RuntimeException('Gagal menulis berkas ke penyimpanan privat.');
        }

        return $absolute;
    }

    public function get(string $disk, string $relativePath): string
    {
        $absolute = $this->resolve($disk, $relativePath);
        if (!is_file($absolute)) {
            throw new HttpException(404, 'Berkas tidak ditemukan.');
        }

        $contents = file_get_contents($absolute);
        if ($contents === false) {
            throw new RuntimeException('Gagal membaca berkas privat.');
        }

        return $contents;
    }

    public function exists(string $disk, string $relativePath): bool
    {
        return is_file($this->resolve($disk, $relativePath));
    }

    public function delete(string $disk, string $relativePath): bool
    {
        $absolute = $this->resolve($disk, $relativePath);

        return is_file($absolute) ? unlink($absolute) : false;
    }

    public function absolutePath(string $disk, string $relativePath): string
    {
        return $this->resolve($disk, $relativePath);
    }

    /**
     * Mencegah path traversal. Nama berkas dinormalisasi dan dibatasi di dalam disk.
     */
    public function resolve(string $disk, string $relativePath): string
    {
        $relativePath = str_replace('\\', '/', $relativePath);
        $relativePath = ltrim($relativePath, '/');

        if ($relativePath === '' || str_contains($relativePath, '..') || str_contains($relativePath, "\0")) {
            throw new HttpException(400, 'Jalur berkas tidak valid.');
        }

        $base = $this->diskPath($disk);
        $absolute = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $realBase = realpath($base) ?: $base;
        $realDir = realpath(dirname($absolute));

        if ($realDir !== false && !str_starts_with($realDir, $realBase)) {
            throw new HttpException(400, 'Jalur berkas berada di luar penyimpanan yang diizinkan.');
        }

        return $absolute;
    }
}
