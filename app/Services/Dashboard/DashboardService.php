<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Core\Database;

final class DashboardService
{
    public function attentionCount(): int
    {
        return (int) Database::connection()->query(
            "SELECT COUNT(*) FROM documents WHERE deleted_at IS NULL AND (needs_review = 1 OR processing_status IN ('failed','cancelled','uploaded','validating','extracting','ocr_processing','analyzing','metadata_generated','indexing'))"
        )->fetchColumn();
    }

    public function metrics(): array
    {
        $pdo = Database::connection();

        return [
            'documents' => (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE deleted_at IS NULL AND status = 'active'")->fetchColumn(),
            'folders' => (int) $pdo->query("SELECT COUNT(*) FROM folders WHERE deleted_at IS NULL")->fetchColumn(),
            'categories' => (int) $pdo->query("SELECT COUNT(*) FROM categories WHERE deleted_at IS NULL")->fetchColumn(),
            'storage_bytes' => (int) $pdo->query("SELECT COALESCE(SUM(file_size),0) FROM documents WHERE deleted_at IS NULL")->fetchColumn(),
            'ocr_done' => (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE ocr_status IN ('done','verified')")->fetchColumn(),
            'ocr_pending' => (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE ocr_status IN ('queued','processing')")->fetchColumn(),
            'ai_done' => (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE ai_status IN ('done','reviewed')")->fetchColumn(),
            'ai_pending_review' => (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE ai_status = 'done'")->fetchColumn(),
            'queue' => (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn(),
            'failed_jobs' => (int) $pdo->query('SELECT COUNT(*) FROM failed_jobs')->fetchColumn(),
            'queue_running' => (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE status = 'running'")->fetchColumn(),
            'processing' => (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE deleted_at IS NULL AND processing_status NOT IN ('completed','failed','cancelled')")->fetchColumn(),
            'processed' => (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE processing_status = 'completed'")->fetchColumn(),
            'failed' => (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE processing_status IN ('failed','cancelled')")->fetchColumn(),
            'new_documents' => (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE deleted_at IS NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn(),
            'needs_review' => (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE needs_review = 1 AND deleted_at IS NULL")->fetchColumn(),
            'by_type' => $pdo->query(
                "SELECT COALESCE(document_type, extension) AS label, COUNT(*) AS total
                 FROM documents WHERE deleted_at IS NULL AND status <> 'trash'
                 GROUP BY COALESCE(document_type, extension) ORDER BY total DESC LIMIT 8"
            )->fetchAll(),
            'recent_documents' => $pdo->query(
                "SELECT id, title, document_number, created_at, status FROM documents WHERE deleted_at IS NULL AND status <> 'trash' ORDER BY id DESC LIMIT 8"
            )->fetchAll(),
            'recent_activities' => $pdo->query(
                'SELECT a.*, u.full_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 8'
            )->fetchAll(),
            'by_category' => $pdo->query(
                "SELECT COALESCE(c.name,'Tanpa kategori') AS label, COUNT(*) AS total
                 FROM documents d LEFT JOIN categories c ON c.id = d.category_id
                 WHERE d.deleted_at IS NULL AND d.status <> 'trash'
                 GROUP BY c.name ORDER BY total DESC LIMIT 8"
            )->fetchAll(),
        ];
    }
}
