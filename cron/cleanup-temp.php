<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$directory = storage_path('temporary');
$ttl = 86400;
$removed = 0;
$started = time();
$maxSeconds = (int) config('queue.max_seconds', 20);

if (is_dir($directory)) {
    foreach (glob($directory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        if ((time() - $started) >= $maxSeconds) {
            break;
        }
        if (is_file($file) && (time() - filemtime($file)) > $ttl) {
            unlink($file);
            $removed++;
        }
    }
}

echo json_encode(['removed' => $removed], JSON_UNESCAPED_UNICODE) . PHP_EOL;
