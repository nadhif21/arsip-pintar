<?php

declare(strict_types=1);

namespace App\Controllers\Retention;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Access\AccessService;
use App\Services\Retention\RetentionService;

final class RetentionController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('retention.manage');
        $service = new RetentionService();

        return $this->view('retention/index', [
            'title' => 'Retensi Arsip',
            'activeNav' => 'retention',
            'breadcrumb' => 'Arsip Pintar / Retensi Arsip',
            'policies' => $service->policies(),
            'due' => $service->dueForReview(),
            'proposals' => Database::connection()->query(
                'SELECT p.*, d.title FROM disposal_proposals p INNER JOIN documents d ON d.id = p.document_id ORDER BY p.id DESC'
            )->fetchAll(),
        ]);
    }

    public function storePolicy(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('retention.manage');
        (new RetentionService())->savePolicy(null, $request->all());
        Session::flash('success', 'Kebijakan retensi disimpan.');

        return $this->redirect('/retention');
    }

    public function propose(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('retention.manage');
        (new RetentionService())->proposeDisposal((int) $request->input('document_id'), (string) $request->input('reason', ''));
        Session::flash('success', 'Usulan pemusnahan dicatat. Dokumen belum dihapus.');

        return $this->redirect('/retention');
    }

    public function review(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('documents.approve');
        (new RetentionService())->reviewProposal((int) $params['id'], (string) $request->input('decision', ''));
        Session::flash('success', 'Usulan retensi ditinjau.');

        return $this->redirect('/retention');
    }

    public function hold(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('retention.manage');
        (new RetentionService())->setLegalHold((int) $request->input('document_id'), (bool) $request->input('hold', true));
        Session::flash('success', 'Status legal hold diperbarui.');

        return $this->redirect('/retention');
    }
}
