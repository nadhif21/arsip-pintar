<?php

declare(strict_types=1);

return [
    'driver' => env('QUEUE_DRIVER', 'database'),
    'batch_size' => (int) env('QUEUE_BATCH_SIZE', 5),
    'max_seconds' => (int) env('QUEUE_MAX_SECONDS', 20),
    'max_attempts' => (int) env('QUEUE_MAX_ATTEMPTS', 3),
    'stale_seconds' => (int) env('QUEUE_STALE_SECONDS', 600),
    'table' => 'jobs',
    'failed_table' => 'failed_jobs',
];
