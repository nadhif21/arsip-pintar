<?php

declare(strict_types=1);

namespace App\Controllers\Versions;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Version\VersionService;

final class VersionController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        return $this->redirect('/documents');
    }

    public function show(Request $request, array $params = []): Response
    {
        $history = (new VersionService())->history((int) $params['id']);

        return $this->view('versions/show', [
            'title' => 'Riwayat versi',
            'activeNav' => 'documents',
            'breadcrumb' => 'Arsip Pintar / Dokumen / Riwayat versi',
            'document' => $history['document'],
            'versions' => $history['versions'],
        ]);
    }

    public function store(Request $request, array $params = []): Response
    {
        $file = $request->file('file');
        if (!is_array($file)) {
            Session::flash('error', 'Berkas versi wajib diunggah.');
            return $this->redirect('/documents/' . $params['id'] . '/versions');
        }
        (new VersionService())->upload((int) $params['id'], $file, (string) $request->input('revision_notes', ''));
        Session::flash('success', 'Versi baru disimpan. Versi sebelumnya tetap dipertahankan.');

        return $this->redirect('/documents/' . $params['id'] . '/versions');
    }

    public function restore(Request $request, array $params = []): Response
    {
        (new VersionService())->restore((int) $params['id'], (int) $params['version']);
        Session::flash('success', 'Versi dipulihkan sebagai versi aktif.');

        return $this->redirect('/documents/' . $params['id'] . '/versions');
    }
}
