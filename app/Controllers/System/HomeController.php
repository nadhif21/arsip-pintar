<?php

declare(strict_types=1);

namespace App\Controllers\System;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;

final class HomeController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        return $this->view('system/home', [
            'title' => 'Arsip Pintar',
            'appName' => (string) config('app.name', 'Arsip Pintar'),
            'environment' => (string) config('app.env', 'production'),
        ], 'layouts/base');
    }
}
