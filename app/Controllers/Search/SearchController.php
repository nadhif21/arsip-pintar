<?php

declare(strict_types=1);

namespace App\Controllers\Search;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\Access\AccessService;
use App\Services\Category\CategoryService;
use App\Services\Folder\FolderService;
use App\Services\Search\SearchService;
use App\Services\User\UserService;

final class SearchController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('search.use');
        $query = (string) $request->query('q', '');
        $mode = (string) $request->query('mode', 'keyword');
        $filters = [
            'category_id' => $request->query('category_id'),
            'folder_id' => $request->query('folder_id'),
            'owner_id' => $request->query('owner_id'),
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'sort' => $request->query('sort', 'updated'),
            'document_type' => $request->query('document_type'),
            'archive_year' => $request->query('archive_year'),
            'status' => $request->query('status'),
            'confidentiality' => $request->query('confidentiality'),
            'issuer' => $request->query('issuer'),
            'tag' => $request->query('tag'),
        ];
        $service = new SearchService();
        $results = $query === '' ? [] : ($mode === 'semantic' ? $service->semantic($query) : $service->search($query, $filters));
        $history = [];
        $saved = [];
        if (Auth::id() !== null) {
            $h = Database::connection()->prepare('SELECT * FROM search_histories WHERE user_id = :id ORDER BY id DESC LIMIT 8');
            $h->execute(['id' => Auth::id()]);
            $history = $h->fetchAll();
            $s = Database::connection()->prepare('SELECT * FROM saved_searches WHERE user_id = :id ORDER BY id DESC');
            $s->execute(['id' => Auth::id()]);
            $saved = $s->fetchAll();
        }

        return $this->view('search/index', [
            'title' => 'Pencarian Pintar',
            'activeNav' => 'search',
            'breadcrumb' => 'Arsip Pintar > Pencarian Pintar',
            'query' => $query,
            'mode' => $mode,
            'filters' => $filters,
            'results' => $results,
            'history' => $history,
            'saved' => $saved,
            'categories' => (new CategoryService())->all(),
            'folders' => (new FolderService())->tree(),
            'users' => (new UserService())->list(),
        ]);
    }

    public function save(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('search.use');
        Database::connection()->prepare(
            'INSERT INTO saved_searches (user_id, name, query, filters_json, created_at) VALUES (:user_id, :name, :query, :filters_json, :created_at)'
        )->execute([
            'user_id' => Auth::id(),
            'name' => (string) $request->input('name', 'Pencarian tersimpan'),
            'query' => (string) $request->input('q', ''),
            'filters_json' => json_encode($request->all(), JSON_UNESCAPED_UNICODE),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->redirect('/search?q=' . urlencode((string) $request->input('q', '')));
    }
}
