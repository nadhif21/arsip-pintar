<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Exceptions\HttpException;

final class BackupService
{
    public function create(?int $userId = null): array
    {
        $stamp = date('Ymd-His');
        $dir = storage_path('backups/backup-' . $stamp);
        mkdir($dir, 0750, true);

        $sqlFile = $dir . DIRECTORY_SEPARATOR . 'database.sql';
        $this->dumpDatabase($sqlFile);
        $this->copyDir(storage_path('originals'), $dir . DIRECTORY_SEPARATOR . 'originals');
        $this->copyDir(storage_path('documents'), $dir . DIRECTORY_SEPARATOR . 'documents');
        $this->copyDir(storage_path('ocr'), $dir . DIRECTORY_SEPARATOR . 'ocr');

        $manifest = [
            'created_at' => date('c'),
            'database' => true,
            'originals' => true,
            'note' => 'Cadangan tidak menyertakan file .env atau API key.',
        ];
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $zipPath = storage_path('backups/backup-' . $stamp . '.zip');
        $this->zipDir($dir, $zipPath);
        $checksum = hash_file('sha256', $zipPath) ?: '';
        $verified = $this->verify($zipPath);

        Database::connection()->prepare(
            'INSERT INTO backups (filename, disk_path, size_bytes, checksum_sha256, includes_database, includes_files, verified, created_by, created_at)
             VALUES (:filename, :disk_path, :size_bytes, :checksum_sha256, 1, 1, :verified, :created_by, :created_at)'
        )->execute([
            'filename' => basename($zipPath),
            'disk_path' => $zipPath,
            'size_bytes' => filesize($zipPath) ?: 0,
            'checksum_sha256' => $checksum,
            'verified' => $verified ? 1 : 0,
            'created_by' => $userId ?? Auth::id(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return [
            'id' => (int) Database::connection()->lastInsertId(),
            'filename' => basename($zipPath),
            'verified' => $verified,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function history(): array
    {
        return Database::connection()->query('SELECT * FROM backups ORDER BY id DESC')->fetchAll();
    }

    public function verify(string $zipPath): bool
    {
        if (!is_file($zipPath)) {
            return false;
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return false;
        }
        $hasSql = $zip->locateName('database.sql') !== false;
        $hasManifest = $zip->locateName('manifest.json') !== false;
        $zip->close();

        return $hasSql && $hasManifest;
    }

    public function restoreTo(string $zipPath, string $targetDir, string $databaseName): void
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $databaseName)) {
            throw new HttpException(422, 'Nama database uji tidak valid.');
        }
        if (!is_file($zipPath)) {
            throw new HttpException(404, 'Berkas cadangan tidak ditemukan.');
        }
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0750, true);
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new HttpException(500, 'Cadangan tidak dapat dibuka.');
        }
        $zip->extractTo($targetDir);
        $zip->close();

        $sql = $targetDir . DIRECTORY_SEPARATOR . 'database.sql';
        if (!is_file($sql)) {
            throw new HttpException(500, 'Dump database tidak ada di dalam cadangan.');
        }

        $pdo = Database::serverConnection();
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$databaseName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $target = new \PDO(
            sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                Config::get('database.host'),
                Config::get('database.port'),
                $databaseName
            ),
            (string) Config::get('database.username'),
            (string) Config::get('database.password'),
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        $target->exec((string) file_get_contents($sql));
    }

    private function dumpDatabase(string $file): void
    {
        $pdo = Database::connection();
        $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        $sql = "-- Arsip Pintar backup\nSET FOREIGN_KEY_CHECKS=0;\n";
        foreach ($tables as $table) {
            $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', (string) $table) . '`')->fetch();
            $sql .= 'DROP TABLE IF EXISTS `' . $table . "`;\n" . ($create['Create Table'] ?? '') . ";\n";
            $rows = $pdo->query('SELECT * FROM `' . $table . '`')->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $columns = array_map(static fn ($col) => '`' . $col . '`', array_keys($row));
                $values = array_map(static function ($value) use ($pdo) {
                    return $value === null ? 'NULL' : $pdo->quote((string) $value);
                }, array_values($row));
                $sql .= 'INSERT INTO `' . $table . '` (' . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ");\n";
            }
        }
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
        file_put_contents($file, $sql);
    }

    private function copyDir(string $source, string $target): void
    {
        if (!is_dir($source)) {
            return;
        }
        mkdir($target, 0750, true);
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $file) {
            $relative = substr($file->getPathname(), strlen($source) + 1);
            if (str_contains(basename($file->getPathname()), '.security-probe')) {
                continue;
            }
            $destination = $target . DIRECTORY_SEPARATOR . $relative;
            if ($file->isDir()) {
                if (!is_dir($destination)) {
                    mkdir($destination, 0750, true);
                }
            } elseif ($file->isFile() && !str_starts_with($file->getFilename(), '.')) {
                $parent = dirname($destination);
                if (!is_dir($parent)) {
                    mkdir($parent, 0750, true);
                }
                copy($file->getPathname(), $destination);
            }
        }
    }

    private function zipDir(string $dir, string $zipPath): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new HttpException(500, 'Tidak dapat membuat berkas ZIP cadangan.');
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $local = substr($file->getPathname(), strlen($dir) + 1);
                $zip->addFile($file->getPathname(), str_replace('\\', '/', $local));
            }
        }
        $zip->close();
    }
}
