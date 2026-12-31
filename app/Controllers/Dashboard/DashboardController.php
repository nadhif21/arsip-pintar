<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\Dashboard\DashboardService;

final class DashboardController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        return $this->view('dashboard/index', [
            'title' => 'Beranda',
            'activeNav' => 'dashboard',
            'breadcrumb' => 'Arsip Pintar > Beranda',
            'metrics' => (new DashboardService())->metrics(),
        ]);
    }
}
