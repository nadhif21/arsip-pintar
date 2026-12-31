<?php

declare(strict_types=1);

namespace App\Controllers\System;

use App\Core\Controller;
use App\Core\Exceptions\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\Storage\StorageService;

/**
 * Unduhan berwenang. Berkas privat tidak dilayani sebagai URL statis.
 * Otorisasi dokumen secara penuh akan dihubungkan saat modul dokumen tersedia.
 */
final class DownloadController extends Controller
{
    public function show(Request $request, array $params = []): Response
    {
        $disk = (string) ($params['disk'] ?? '');
        $path = (string) ($params['path'] ?? '');

        $allowedDisks = ['documents', 'originals', 'processed', 'thumbnails', 'previews', 'exports'];
        if (!in_array($disk, $allowedDisks, true)) {
            throw new HttpException(404, 'Berkas tidak ditemukan.');
        }

        $storage = new StorageService();
        $absolute = $storage->absolutePath($disk, $path);

        if (!$storage->exists($disk, $path)) {
            throw new HttpException(404, 'Berkas tidak ditemukan.');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($absolute) ?: 'application/octet-stream';

        return Response::download($absolute, basename($absolute), $mime);
    }
}
