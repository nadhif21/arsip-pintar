<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Kontrak otorisasi dasar.
 * Setiap modul menambahkan policy sendiri tanpa mengubah Core.
 */
abstract class Policy
{
    abstract public function allows(?int $userId, string $ability, mixed $resource = null): bool;

    public function denyUnless(?int $userId, string $ability, mixed $resource = null): void
    {
        if (!$this->allows($userId, $ability, $resource)) {
            throw new \App\Core\Exceptions\HttpException(403, 'Anda tidak berwenang melakukan tindakan ini.');
        }
    }
}
