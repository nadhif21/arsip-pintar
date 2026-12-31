<?php

declare(strict_types=1);

namespace App\Controllers\Technical;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\Document\DocumentService;
use App\Services\Technical\TechnicalDocumentService;

final class TechnicalController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        return $this->redirect('/documents');
    }

    public function show(Request $request, array $params = []): Response
    {
        $service = new TechnicalDocumentService();
        $document = (new DocumentService())->findOrFail((int) $params['id']);
        $meta = $service->find((int) $document['id']) ?? $service->analyze((int) $document['id']);

        return $this->view('technical/show', [
            'title' => $document['title'],
            'activeNav' => 'documents',
            'breadcrumb' => 'Arsip Pintar / Dokumen / Detail teknis',
            'document' => $document,
            'meta' => $meta,
        ]);
    }
}
