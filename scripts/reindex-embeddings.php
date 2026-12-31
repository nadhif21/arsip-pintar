<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/app.php';

$ids = App\Core\Database::connection()->query('SELECT id FROM documents WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN);
$service = new App\Services\Search\EmbeddingService();
foreach ($ids as $id) {
    $service->index((int) $id);
    echo 'indexed=' . $id . PHP_EOL;
}
$count = App\Core\Database::connection()->query('SELECT COUNT(*) FROM document_embeddings')->fetchColumn();
echo 'embeddings=' . $count . PHP_EOL;
