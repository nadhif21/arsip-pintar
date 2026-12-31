<?php

declare(strict_types=1);

use App\Controllers\System\HealthController;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Services\Dashboard\DashboardService;
use App\Services\Search\SearchService;

return static function (Router $router): void {
    $router->group(['prefix' => 'api', 'middleware' => ['headers']], static function (Router $router): void {
        $router->get('/health', [HealthController::class, 'show'], [], 'api.health');
    });

    $router->group(['prefix' => 'api', 'middleware' => ['headers', 'auth']], static function (Router $router): void {
        $router->get('/dashboard', static function () {
            return Response::json(['success' => true, 'data' => (new DashboardService())->metrics()]);
        });
        $router->get('/search', static function (Request $request) {
            $results = (new SearchService())->search((string) $request->query('q', ''));
            return Response::json(['success' => true, 'data' => $results, 'user' => Auth::id()]);
        });
        $router->get('/documents/{id}/processing', [\App\Controllers\Documents\DocumentController::class, 'processingStatus']);
    });

    $router->group(['prefix' => 'api', 'middleware' => ['headers', 'auth', 'csrf', 'rate']], static function (Router $router): void {
        $router->post('/ai/chat/{id}/stream', [\App\Controllers\AI\AiController::class, 'stream']);
        $router->post('/ai/chat/{id}/regenerate', [\App\Controllers\AI\AiController::class, 'regenerate']);
    });
};
