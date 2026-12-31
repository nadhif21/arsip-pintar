<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use RuntimeException;

class HttpException extends RuntimeException
{
    public function __construct(
        private readonly int $statusCode,
        string $message = '',
        ?\Throwable $previous = null
    ) {
        parent::__construct($message !== '' ? $message : self::defaultMessage($statusCode), $statusCode, $previous);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    private static function defaultMessage(int $statusCode): string
    {
        return match ($statusCode) {
            400 => 'Permintaan tidak valid.',
            401 => 'Autentikasi diperlukan.',
            403 => 'Akses ditolak.',
            404 => 'Halaman tidak ditemukan.',
            405 => 'Metode HTTP tidak diizinkan.',
            419 => 'Sesi kedaluwarsa atau token CSRF tidak valid.',
            422 => 'Data yang dikirim tidak valid.',
            429 => 'Terlalu banyak permintaan.',
            500 => 'Terjadi kesalahan internal.',
            503 => 'Layanan tidak tersedia.',
            default => 'Terjadi kesalahan HTTP.',
        };
    }
}
