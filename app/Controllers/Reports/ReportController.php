<?php

declare(strict_types=1);

namespace App\Controllers\Reports;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\Access\AccessService;
use App\Services\Reporting\ReportService;

final class ReportController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('reports.view');
        $filters = [
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
        ];

        return $this->view('reports/index', [
            'title' => 'Laporan',
            'activeNav' => 'reports',
            'breadcrumb' => 'Arsip Pintar / Laporan',
            'summary' => (new ReportService())->summarize($filters),
            'filters' => $filters,
        ]);
    }

    public function export(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('reports.view');
        $summary = (new ReportService())->summarize([
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
        ]);
        $format = (string) $request->query('format', 'csv');
        if ($format === 'pdf') {
            return Response::make((new ReportService())->exportPdf($summary), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="laporan-arsip-pintar.pdf"',
            ]);
        }
        $csv = (new ReportService())->exportCsv($summary);
        if ($format === 'excel') {
            return Response::make($csv, 200, [
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="laporan-arsip-pintar.xls"',
            ]);
        }

        return Response::make($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="laporan-arsip-pintar.csv"',
        ]);
    }
}
