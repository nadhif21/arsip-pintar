<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use App\Core\Database;

final class ReportService implements ReportingServiceInterface
{
    public function summarize(array $filters = []): array
    {
        $pdo = Database::connection();
        $from = $filters['date_from'] ?? null;
        $to = $filters['date_to'] ?? null;
        $dateSql = '';
        $params = [];
        if ($from) {
            $dateSql .= ' AND created_at >= :date_from';
            $params['date_from'] = $from . ' 00:00:00';
        }
        if ($to) {
            $dateSql .= ' AND created_at <= :date_to';
            $params['date_to'] = $to . ' 23:59:59';
        }

        $count = static function (string $sql) use ($pdo, $params): int {
            $statement = $pdo->prepare($sql);
            $statement->execute($params);

            return (int) $statement->fetchColumn();
        };

        return [
            'documents' => $count("SELECT COUNT(*) FROM documents WHERE deleted_at IS NULL AND status <> 'trash' {$dateSql}"),
            'archived' => $count("SELECT COUNT(*) FROM documents WHERE status = 'archived' {$dateSql}"),
            'ocr_done' => $count("SELECT COUNT(*) FROM documents WHERE ocr_status IN ('done','verified') {$dateSql}"),
            'ai_done' => $count("SELECT COUNT(*) FROM documents WHERE ai_status IN ('done','reviewed') {$dateSql}"),
            'storage_bytes' => (int) $pdo->query("SELECT COALESCE(SUM(file_size),0) FROM documents WHERE deleted_at IS NULL")->fetchColumn(),
            'users' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE deleted_at IS NULL")->fetchColumn(),
            'by_category' => $pdo->query(
                "SELECT COALESCE(c.name, 'Tanpa kategori') AS label, COUNT(*) AS total
                 FROM documents d LEFT JOIN categories c ON c.id = d.category_id
                 WHERE d.deleted_at IS NULL AND d.status <> 'trash'
                 GROUP BY c.name ORDER BY total DESC"
            )->fetchAll(),
            'by_status' => $pdo->query(
                "SELECT status AS label, COUNT(*) AS total FROM documents WHERE deleted_at IS NULL GROUP BY status"
            )->fetchAll(),
            'ocr' => $pdo->query("SELECT ocr_status AS label, COUNT(*) AS total FROM documents WHERE deleted_at IS NULL GROUP BY ocr_status")->fetchAll(),
            'ai_usage' => $pdo->query("SELECT feature AS label, COUNT(*) AS total FROM ai_usage_logs GROUP BY feature")->fetchAll(),
            'access' => $pdo->query(
                "SELECT action AS label, COUNT(*) AS total FROM document_access_logs GROUP BY action"
            )->fetchAll(),
            'retention' => $pdo->query("SELECT status AS label, COUNT(*) AS total FROM retention_records GROUP BY status")->fetchAll(),
        ];
    }

    public function exportCsv(array $summary): string
    {
        $lines = ["metric,value"];
        foreach (['documents', 'archived', 'ocr_done', 'ai_done', 'storage_bytes', 'users'] as $key) {
            $lines[] = $key . ',' . $summary[$key];
        }

        return implode("\n", $lines) . "\n";
    }

    public function exportPdf(array $summary): string
    {
        $text = "Laporan Arsip Pintar\n";
        foreach (['documents', 'archived', 'ocr_done', 'ai_done', 'storage_bytes', 'users'] as $key) {
            $text .= $key . ': ' . $summary[$key] . "\n";
        }
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = "BT /F1 12 Tf 50 760 Td (" . str_replace("\n", ") Tj T* (", $escaped) . ") Tj ET";
        $objects = [];
        $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>';
        $objects[] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer << /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";

        return $pdf;
    }
}
