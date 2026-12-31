<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Services\Retention\RetentionService;

$updated = (new RetentionService())->checkDue();
echo json_encode(['updated' => $updated], JSON_UNESCAPED_UNICODE) . PHP_EOL;
