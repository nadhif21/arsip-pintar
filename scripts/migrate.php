<?php

declare(strict_types=1);

$app = require dirname(__DIR__) . '/bootstrap/app.php';

use App\Core\Database;
use App\Core\Migrator;

try {
    $migrator = new Migrator(Database::connection());
    $ran = $migrator->migrate();
    echo $ran === [] ? "Tidak ada migrasi baru." . PHP_EOL : "Migrasi dijalankan: " . implode(', ', $ran) . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
