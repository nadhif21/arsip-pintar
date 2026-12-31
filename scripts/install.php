<?php

declare(strict_types=1);

$root = dirname(__DIR__);

require $root . '/vendor/autoload.php';

use App\Core\Config;
use App\Core\Database;
use App\Core\Env;
use App\Core\Migrator;

echo "Arsip Pintar — instalasi fondasi" . PHP_EOL;

$envFile = $root . DIRECTORY_SEPARATOR . '.env';
$example = $root . DIRECTORY_SEPARATOR . '.env.example';

if (!is_file($envFile)) {
    if (!copy($example, $envFile)) {
        fwrite(STDERR, "Gagal menyalin .env.example menjadi .env" . PHP_EOL);
        exit(1);
    }
    echo "File .env dibuat dari .env.example" . PHP_EOL;
}

Env::load($envFile);
Config::load($root . '/config');

$currentKey = (string) env('APP_KEY', '');
if ($currentKey === '') {
    $key = 'base64:' . base64_encode(random_bytes(32));
    $contents = (string) file_get_contents($envFile);
    $contents = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=' . $key, $contents) ?? $contents;
    file_put_contents($envFile, $contents);
    echo "APP_KEY dibuat." . PHP_EOL;
}

$directories = [
    'storage/documents',
    'storage/originals',
    'storage/processed',
    'storage/thumbnails',
    'storage/previews',
    'storage/ocr',
    'storage/temporary',
    'storage/exports',
    'storage/backups',
    'storage/logs',
    'storage/framework/sessions',
    'storage/framework/cache',
];

foreach ($directories as $directory) {
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $directory);
    if (!is_dir($path) && !mkdir($path, 0750, true) && !is_dir($path)) {
        fwrite(STDERR, "Gagal membuat direktori {$directory}" . PHP_EOL);
        exit(1);
    }
}

echo "Direktori storage siap." . PHP_EOL;

try {
    $database = (string) Config::get('database.database');
    $charset = (string) Config::get('database.charset', 'utf8mb4');
    $collation = (string) Config::get('database.collation', 'utf8mb4_unicode_ci');

    if (preg_match('/^[A-Za-z0-9_]+$/', $database) !== 1) {
        throw new RuntimeException('Nama database tidak valid.');
    }

    $server = Database::serverConnection();
    $server->exec("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET {$charset} COLLATE {$collation}");
    echo "Database {$database} siap." . PHP_EOL;

    $migrator = new Migrator(Database::connection());
    $ran = $migrator->migrate();
    echo $ran === [] ? "Tidak ada migrasi baru." . PHP_EOL : "Migrasi dijalankan: " . implode(', ', $ran) . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, "Instalasi database belum selesai: " . $exception->getMessage() . PHP_EOL);
    fwrite(STDERR, "Pastikan MySQL berjalan, lalu ulangi: php scripts/install.php" . PHP_EOL);
    exit(1);
}

echo "Instalasi fondasi selesai." . PHP_EOL;
