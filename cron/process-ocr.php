<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Services\Queue\QueueService;

// Job OCR akan didaftarkan saat modul OCR diimplementasikan.
$result = (new QueueService())->work('ocr');
echo json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL;
