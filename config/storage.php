<?php

declare(strict_types=1);

return [
    'root' => env('STORAGE_PATH', 'storage'),
    'disks' => [
        'documents' => 'documents',
        'originals' => 'originals',
        'processed' => 'processed',
        'thumbnails' => 'thumbnails',
        'previews' => 'previews',
        'ocr' => 'ocr',
        'temporary' => 'temporary',
        'exports' => 'exports',
        'backups' => 'backups',
        'logs' => 'logs',
    ],
    'private' => true,
    'permissions' => 0750,
];
