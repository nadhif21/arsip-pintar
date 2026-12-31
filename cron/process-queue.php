<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Services\Queue\QueueService;

$result = (new QueueService())->work('all');
echo json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL;
