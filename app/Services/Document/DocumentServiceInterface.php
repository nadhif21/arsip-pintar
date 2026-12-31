<?php

declare(strict_types=1);

namespace App\Services\Document;

/**
 * Kontrak modul Document Management.
 * Implementasi lengkap dikerjakan pada tahap fitur, bukan pada fondasi ini.
 */
interface DocumentServiceInterface
{
    public function find(int $id): ?array;
}
