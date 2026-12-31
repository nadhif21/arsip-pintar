<?php

declare(strict_types=1);

namespace App\Controllers\OCR;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Access\AccessService;
use App\Services\OCR\OcrPipeline;

final class OcrController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('ocr.process');

        return $this->redirect('/processing');
    }

    public function process(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('ocr.process');
        (new OcrPipeline())->process((int) $request->input('document_id'), [
            'language' => (string) $request->input('language', config('ocr.language')),
        ]);
        Session::flash('success', 'Pemindaian dijalankan ulang.');

        return $this->redirect('/documents/' . (int) $request->input('document_id') . '/processing');
    }

    public function save(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('ocr.process');
        (new OcrPipeline())->saveCorrection(
            (int) $params['id'],
            (string) $request->input('corrected_text', ''),
            (int) Auth::id(),
            (bool) $request->input('verify')
        );
        Session::flash('success', 'Hasil pindaian disimpan.');
        $statement = Database::connection()->prepare('SELECT document_id FROM ocr_results WHERE id = :id LIMIT 1');
        $statement->execute(['id' => (int) $params['id']]);
        $documentId = (int) $statement->fetchColumn();

        return $this->redirect($documentId > 0 ? '/documents/' . $documentId : '/documents');
    }
}
