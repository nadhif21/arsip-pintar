<?php

declare(strict_types=1);

namespace App\Services\Storage;

use App\Core\Config;
use App\Core\Exceptions\ValidationException;

final class UploadValidator
{
    /**
     * @param array<string, mixed> $file Struktur $_FILES per berkas.
     * @return array{extension: string, mime: string, size: int, original_name: string}
     */
    public function validate(array $file): array
    {
        $errors = [];

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors['file'][] = 'Unggahan berkas gagal atau tidak lengkap.';
            throw new ValidationException($errors);
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        $original = (string) ($file['name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));

        if ($tmp === '' || !is_uploaded_file($tmp)) {
            $errors['file'][] = 'Berkas unggahan tidak valid.';
        }

        $blocked = Config::get('upload.blocked_extensions', []);
        if (in_array($extension, $blocked, true)) {
            $errors['file'][] = 'Jenis berkas ini dilarang.';
        }

        $allowed = Config::get('upload.allowed_extensions', []);
        if (!in_array($extension, $allowed, true)) {
            $errors['file'][] = 'Ekstensi berkas tidak diizinkan.';
        }

        $maxBytes = ((int) Config::get('upload.max_size_mb', 20)) * 1024 * 1024;
        if ($size <= 0 || $size > $maxBytes) {
            $errors['file'][] = 'Ukuran berkas melebihi batas yang diizinkan.';
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $tmp !== '' && is_file($tmp) ? (string) $finfo->file($tmp) : '';
        $allowedMimes = Config::get('upload.allowed_mimes.' . $extension, []);

        $loose = ['application/octet-stream', 'application/zip', 'application/x-zip-compressed', 'text/xml', 'application/xml', 'image/svg+xml', 'text/csv', 'application/csv'];
        if ($mime === '') {
            $errors['file'][] = 'Tipe MIME berkas tidak sesuai dengan kebijakan unggahan.';
        } elseif (is_array($allowedMimes) && $allowedMimes !== [] && !in_array($mime, $allowedMimes, true) && !in_array($mime, $loose, true)) {
            $errors['file'][] = 'Tipe MIME berkas tidak sesuai dengan kebijakan unggahan.';
        }

        $inspection = (new \App\Services\Document\FormatInspector())->inspect($tmp, $extension, $mime);
        if (($inspection['integrity'] ?? 'ok') !== 'ok') {
            $errors['file'][] = 'Integritas berkas tidak sesuai dengan ekstensi yang diunggah.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'extension' => $extension,
            'mime' => $mime,
            'size' => $size,
            'original_name' => $original,
        ];
    }
}
