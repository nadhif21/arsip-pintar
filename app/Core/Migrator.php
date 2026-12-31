<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

final class Migrator
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function ensureRepository(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(191) NOT NULL UNIQUE,
                batch INT UNSIGNED NOT NULL,
                executed_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /**
     * @return list<string>
     */
    public function pending(): array
    {
        $this->ensureRepository();
        $executed = $this->pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $files = glob(base_path('database/migrations/*.sql')) ?: [];
        sort($files, SORT_STRING);

        $pending = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (!in_array($name, $executed, true)) {
                $pending[] = $file;
            }
        }

        return $pending;
    }

    /**
     * @return list<string>
     */
    public function migrate(): array
    {
        $pending = $this->pending();
        if ($pending === []) {
            return [];
        }

        $batch = (int) $this->pdo->query('SELECT COALESCE(MAX(batch), 0) FROM migrations')->fetchColumn() + 1;
        $ran = [];

        foreach ($pending as $file) {
            $sql = file_get_contents($file);
            if ($sql === false || trim($sql) === '') {
                throw new RuntimeException('Migrasi kosong atau tidak terbaca: ' . basename($file));
            }

            try {
                foreach ($this->splitStatements($sql) as $statement) {
                    $this->pdo->exec($statement);
                }
                $insert = $this->pdo->prepare(
                    'INSERT INTO migrations (migration, batch, executed_at) VALUES (:migration, :batch, :executed_at)'
                );
                $insert->execute([
                    'migration' => basename($file),
                    'batch' => $batch,
                    'executed_at' => date('Y-m-d H:i:s'),
                ]);
                $ran[] = basename($file);
            } catch (\Throwable $exception) {
                throw $exception;
            }
        }

        return $ran;
    }

    /** @return list<string> */
    private function splitStatements(string $sql): array
    {
        $parts = preg_split('/;\s*[\r\n]+/', $sql) ?: [];
        $statements = [];

        foreach ($parts as $part) {
            $statement = trim($part);
            $statement = preg_replace('/^--.*$/m', '', $statement) ?? $statement;
            $statement = trim($statement);
            if ($statement !== '') {
                $statements[] = $statement;
            }
        }

        return $statements;
    }
}
