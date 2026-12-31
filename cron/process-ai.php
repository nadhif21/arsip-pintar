<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Services\Queue\QueueService;

// Job AI akan didaftarkan saat modul AI diimplementasikan.
$result = (new QueueService())->work('ai');
echo json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL;
