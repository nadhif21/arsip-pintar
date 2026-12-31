<?php

declare(strict_types=1);

namespace App\Controllers\Folders;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Access\AccessService;
use App\Services\Category\CategoryService;
use App\Services\Document\DocumentService;
use App\Services\Folder\FolderService;

final class FolderController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        return $this->browse($request, null);
    }

    public function show(Request $request, array $params = []): Response
    {
        return $this->browse($request, (int) $params['id']);
    }

    public function categories(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('documents.read');

        return $this->view('folders/categories', [
            'title' => 'Kategori',
            'activeNav' => 'categories',
            'breadcrumb' => 'Arsip Pintar > Kategori',
            'categories' => (new CategoryService())->all(),
        ]);
    }

    public function store(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('folders.manage');
        $data = $this->validate($request, ['name' => 'required|max:191']);
        $folders = new FolderService();
        $folders->create($request->all());
        Session::flash('success', 'Folder dibuat.');
        $parentId = !empty($data['parent_id']) ? (int) $data['parent_id'] : (int) $request->input('parent_id', 0);

        return $this->redirect($folders->url($parentId > 0 ? $parentId : null));
    }

    public function rename(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('folders.manage');
        $folders = new FolderService();
        $folder = $folders->find((int) $params['id']);
        $folders->rename((int) $params['id'], (string) $request->input('name', ''));
        Session::flash('success', 'Folder diganti namanya.');
        $parentId = $folder['parent_id'] !== null ? (int) $folder['parent_id'] : null;

        return $this->redirect($folders->url($parentId));
    }

    public function destroy(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('folders.manage');
        $folders = new FolderService();
        $folder = $folders->find((int) $params['id']);
        $folders->delete((int) $params['id']);
        Session::flash('success', 'Folder dihapus.');
        $parentId = $folder['parent_id'] !== null ? (int) $folder['parent_id'] : null;

        return $this->redirect($folders->url($parentId));
    }

    public function storeCategory(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('categories.manage');
        $this->validate($request, ['name' => 'required|max:191']);
        (new CategoryService())->save(null, $request->all());
        Session::flash('success', 'Kategori disimpan.');

        return $this->redirect('/categories');
    }

    public function destroyCategory(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('categories.manage');
        (new CategoryService())->delete((int) $params['id']);
        Session::flash('success', 'Kategori dihapus.');

        return $this->redirect('/categories');
    }

    private function browse(Request $request, ?int $folderId): Response
    {
        AccessService::requirePermission('documents.read');
        $folders = new FolderService();
        $current = $folderId !== null && $folderId > 0 ? $folders->find($folderId) : null;
        $query = trim((string) $request->query('q', ''));
        $display = (string) $request->query('view', 'details') === 'icons' ? 'icons' : 'details';
        $page = max(1, (int) $request->query('page', 1));
        $children = $folders->children($current !== null ? (int) $current['id'] : null);
        if ($query !== '') {
            $needle = mb_strtolower($query);
            $children = array_values(array_filter(
                $children,
                static fn (array $folder): bool => str_contains(mb_strtolower((string) $folder['name']), $needle)
            ));
        }
        $documents = (new DocumentService())->paginate([
            'folder_id' => $current !== null ? (int) $current['id'] : 0,
            'status' => 'not_trash',
            'q' => $query,
        ], $page, 50);
        $ancestors = $current !== null ? $folders->ancestors((int) $current['id']) : [];
        $crumb = 'Arsip Pintar > Folder';
        foreach ($ancestors as $folder) {
            $crumb .= ' > ' . $folder['name'];
        }
        $parentId = $current !== null && $current['parent_id'] !== null ? (int) $current['parent_id'] : null;
        $upUrl = $current === null ? null : $folders->url($parentId);

        return $this->view('folders/index', [
            'title' => $current !== null ? (string) $current['name'] : 'Folder',
            'activeNav' => 'folders',
            'breadcrumb' => $crumb,
            'current' => $current,
            'ancestors' => $ancestors,
            'children' => $children,
            'documents' => $documents['items'],
            'totalDocuments' => $documents['total'],
            'page' => $page,
            'perPage' => 50,
            'folderTree' => $folders->nested(),
            'q' => $query,
            'display' => $display,
            'upUrl' => $upUrl,
            'pageScript' => 'folders.js',
        ]);
    }
}
