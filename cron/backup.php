<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Core\Logger;
use App\Services\Backup\BackupService;

$started = time();
$result = (new BackupService())->create(null);
Logger::info('Cadangan lengkap dibuat.', ['file' => $result['filename'], 'elapsed' => time() - $started]);

echo json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL;
