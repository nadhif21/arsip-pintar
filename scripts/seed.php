<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/app.php';
require dirname(__DIR__) . '/database/seeds/DatabaseSeeder.php';

$seeder = new DatabaseSeeder();
$seeder->run();

echo "Seeder selesai. Data acuan sistem telah disiapkan. Tidak ada dokumen contoh yang dibuat." . PHP_EOL;
