<?php

declare(strict_types=1);

namespace App\Services\OCR;

use App\Core\Database;
use App\Services\Document\DocumentProcessingService;
use App\Services\Document\DocumentService;
use App\Services\Notification\NotificationService;

final class OcrPipeline
{
    public function __construct(
        private readonly DocumentService $documents = new DocumentService(),
        private readonly DocumentProcessingService $processing = new DocumentProcessingService()
    ) {
    }

    public function process(int $documentId, array $options = []): int
    {
        $document = $this->documents->find($documentId);
        if ($document === null) {
            throw new \RuntimeException('Dokumen OCR tidak ditemukan.');
        }

        $this->processing->run($documentId, true);
        $ocr = Database::connection()->prepare('SELECT id FROM ocr_results WHERE document_id = :id ORDER BY id DESC LIMIT 1');
        $ocr->execute(['id' => $documentId]);
        $ocrId = (int) $ocr->fetchColumn();

        NotificationService::send(
            (int) $document['owner_id'],
            'ocr',
            'Pemindaian selesai',
            (string) $document['title'],
            '/documents/' . $documentId
        );

        return $ocrId;
    }

    public function saveCorrection(int $ocrId, string $text, int $userId, bool $verify = false): void
    {
        $pdo = Database::connection();
        $row = $pdo->prepare('SELECT * FROM ocr_results WHERE id = :id');
        $row->execute(['id' => $ocrId]);
        $ocr = $row->fetch();
        if ($ocr === false) {
            throw new \RuntimeException('Hasil OCR tidak ditemukan.');
        }

        $pdo->prepare(
            'UPDATE ocr_results SET corrected_text = :corrected_text, status = :status, verified_by = :verified_by, verified_at = :verified_at, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'corrected_text' => $text,
            'status' => $verify ? 'verified' : 'done',
            'verified_by' => $verify ? $userId : null,
            'verified_at' => $verify ? date('Y-m-d H:i:s') : null,
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $ocrId,
        ]);
        if ($verify) {
            $pdo->prepare('UPDATE documents SET ocr_status = \'verified\' WHERE id = :id')->execute(['id' => $ocr['document_id']]);
        }
        $this->documents->reindex((int) $ocr['document_id']);
    }
}
