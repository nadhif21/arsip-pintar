<?php

declare(strict_types=1);

namespace App\Controllers\OCR;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\OCR\BrowserOcrService;

final class BrowserOcrController extends Controller
{
    public function task(Request $request, array $params = []): Response
    {
        return $this->json([
            'success' => true,
            'data' => (new BrowserOcrService())->task((int) $params['id']),
        ]);
    }

    public function prepare(Request $request, array $params = []): Response
    {
        $data = (new BrowserOcrService())->prepare(
            (int) $params['id'],
            (int) $request->input('job_id', 0),
            (int) $request->input('page_count', 1)
        );

        return $this->json(['success' => true, 'data' => $data]);
    }

    public function savePage(Request $request, array $params = []): Response
    {
        $data = (new BrowserOcrService())->savePage((int) $params['id'], $request->all());

        return $this->json(['success' => true, 'data' => $data]);
    }

    public function complete(Request $request, array $params = []): Response
    {
        $data = (new BrowserOcrService())->complete(
            (int) $params['id'],
            (int) $request->input('job_id', 0)
        );

        return $this->json(['success' => true, 'data' => $data]);
    }

    public function heartbeat(Request $request, array $params = []): Response
    {
        (new BrowserOcrService())->heartbeat(
            (int) $params['id'],
            (int) $request->input('job_id', 0)
        );

        return $this->json(['success' => true]);
    }

    public function raster(Request $request, array $params = []): Response
    {
        $png = (new BrowserOcrService())->raster((int) $params['id'], (int) $params['page']);

        return new Response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
