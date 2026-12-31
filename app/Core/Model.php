<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;

/**
 * Model dasar. Semua query harus memakai prepared statement.
 */
abstract class Model
{
    protected string $table = '';

    protected string $primaryKey = 'id';

    protected function db(): PDO
    {
        return Database::connection();
    }

    /**
     * @param array<int|string, mixed> $params
     */
    protected function query(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->db()->prepare($sql);
        $statement->execute($params);

        return $statement;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    protected function fetch(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return list<array<string, mixed>>
     */
    protected function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    public function find(int|string $id): ?array
    {
        $this->assertTable();

        return $this->fetch(
            sprintf('SELECT * FROM `%s` WHERE `%s` = :id LIMIT 1', $this->table, $this->primaryKey),
            ['id' => $id]
        );
    }

    /** @return list<array<string, mixed>> */
    public function all(int $limit = 100, int $offset = 0): array
    {
        $this->assertTable();
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        return $this->fetchAll(
            sprintf('SELECT * FROM `%s` ORDER BY `%s` DESC LIMIT %d OFFSET %d', $this->table, $this->primaryKey, $limit, $offset)
        );
    }

    private function assertTable(): void
    {
        if ($this->table === '' || preg_match('/^[A-Za-z0-9_]+$/', $this->table) !== 1) {
            throw new \RuntimeException('Nama tabel model tidak valid.');
        }
    }
}
