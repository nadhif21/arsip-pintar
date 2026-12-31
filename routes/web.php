<?php

declare(strict_types=1);

use App\Controllers\AI\AiController;
use App\Controllers\Auth\AuthController;
use App\Controllers\Dashboard\DashboardController;
use App\Controllers\Documents\DocumentController;
use App\Controllers\Folders\FolderController;
use App\Controllers\OCR\OcrController;
use App\Controllers\Reports\ReportController;
use App\Controllers\Retention\RetentionController;
use App\Controllers\Search\SearchController;
use App\Controllers\Settings\SettingController;
use App\Controllers\System\HealthController;
use App\Controllers\Technical\TechnicalController;
use App\Controllers\Users\UserController;
use App\Controllers\Versions\VersionController;
use App\Core\Auth;
use App\Core\Response;
use App\Core\Router;

return static function (Router $router): void {
    $router->group(['middleware' => ['headers']], static function (Router $router): void {
        $router->get('/health', [HealthController::class, 'show'], [], 'health');

        $router->group(['middleware' => ['guest']], static function (Router $router): void {
            $router->get('/login', [AuthController::class, 'showLogin'], [], 'login');
        });

        $router->group(['middleware' => ['csrf']], static function (Router $router): void {
            $router->post('/login', [AuthController::class, 'login']);
        });

        $router->get('/', static function () {
            return Response::redirect(url(Auth::check() ? '/dashboard' : '/login'));
        });

        $router->group(['middleware' => ['auth']], static function (Router $router): void {
            $router->get('/dashboard', [DashboardController::class, 'index']);
            $router->get('/documents', [DocumentController::class, 'index']);
            $router->get('/processing', [DocumentController::class, 'processingIndex']);
            $router->get('/documents/create', [DocumentController::class, 'create']);
            $router->get('/documents/{id}', [DocumentController::class, 'show']);
            $router->get('/documents/{id}/processing', [DocumentController::class, 'processing']);
            $router->get('/documents/{id}/review', [DocumentController::class, 'review']);
            $router->get('/documents/{id}/download', [DocumentController::class, 'download']);
            $router->get('/documents/{id}/preview', [DocumentController::class, 'preview']);
            $router->get('/documents/{id}/ocr/raster/{page}', [\App\Controllers\OCR\BrowserOcrController::class, 'raster']);
            $router->get('/versions', [VersionController::class, 'index']);
            $router->get('/documents/{id}/versions', [VersionController::class, 'show']);
            $router->get('/folders', [FolderController::class, 'index']);
            $router->get('/folders/{id}', [FolderController::class, 'show']);
            $router->get('/categories', [FolderController::class, 'categories']);
            $router->get('/search', [SearchController::class, 'index']);
            $router->get('/ocr', [OcrController::class, 'index']);
            $router->get('/ai', [AiController::class, 'index']);
            $router->get('/ai/chat', [AiController::class, 'chat']);
            $router->get('/ai/chat/{id}', [AiController::class, 'chat']);
            $router->get('/technical', [TechnicalController::class, 'index']);
            $router->get('/technical/{id}', [TechnicalController::class, 'show']);
            $router->get('/retention', [RetentionController::class, 'index']);
            $router->get('/reports', [ReportController::class, 'index']);
            $router->get('/reports/export', [ReportController::class, 'export']);
            $router->get('/users', [UserController::class, 'index']);
            $router->get('/profile', [UserController::class, 'profile']);
            $router->get('/settings', [SettingController::class, 'index']);
            $router->get('/help', [SettingController::class, 'help']);
            $router->get('/notifications', [SettingController::class, 'notifications']);
        });

        $router->group(['middleware' => ['auth', 'csrf']], static function (Router $router): void {
            $router->post('/logout', [AuthController::class, 'logout']);
            $router->post('/documents', [DocumentController::class, 'store']);
            $router->post('/documents/bulk', [DocumentController::class, 'bulk']);
            $router->post('/documents/{id}', [DocumentController::class, 'update']);
            $router->post('/documents/{id}/review', [DocumentController::class, 'saveReview']);
            $router->post('/documents/{id}/reanalyze', [DocumentController::class, 'reanalyze']);
            $router->post('/documents/{id}/processing/resume', [DocumentController::class, 'resumeProcessing']);
            $router->post('/documents/{id}/processing/cancel', [DocumentController::class, 'cancelProcessing']);
            $router->post('/documents/{id}/action', [DocumentController::class, 'action']);
            $router->post('/documents/{id}/versions', [VersionController::class, 'store']);
            $router->post('/documents/{id}/versions/{version}/restore', [VersionController::class, 'restore']);
            $router->post('/folders', [FolderController::class, 'store']);
            $router->post('/folders/{id}/rename', [FolderController::class, 'rename']);
            $router->post('/folders/{id}/delete', [FolderController::class, 'destroy']);
            $router->post('/categories', [FolderController::class, 'storeCategory']);
            $router->post('/categories/{id}/delete', [FolderController::class, 'destroyCategory']);
            $router->post('/search/save', [SearchController::class, 'save']);
            $router->post('/ocr/process', [OcrController::class, 'process']);
            $router->post('/ocr/{id}', [OcrController::class, 'save']);
            $router->post('/ai/analyze', [AiController::class, 'analyze']);
            $router->post('/ai/{id}/review', [AiController::class, 'review']);
            $router->post('/ai/chat', [AiController::class, 'startChat']);
            $router->post('/ai/chat/{id}', [AiController::class, 'ask']);
            $router->post('/ai/chat/{id}/rename', [AiController::class, 'renameChat']);
            $router->post('/ai/chat/{id}/delete', [AiController::class, 'deleteChat']);
            $router->post('/ai/chat/{id}/clear', [AiController::class, 'clearChat']);
            $router->post('/ai/chat/{id}/feedback', [AiController::class, 'feedback']);
            $router->post('/ai/chat/{id}/context', [AiController::class, 'saveContext']);
            $router->post('/retention/policies', [RetentionController::class, 'storePolicy']);
            $router->post('/retention/propose', [RetentionController::class, 'propose']);
            $router->post('/retention/proposals/{id}', [RetentionController::class, 'review']);
            $router->post('/retention/hold', [RetentionController::class, 'hold']);
            $router->post('/users', [UserController::class, 'store']);
            $router->post('/users/{id}', [UserController::class, 'update']);
            $router->post('/users/{id}/status', [UserController::class, 'status']);
            $router->post('/users/{id}/password', [UserController::class, 'resetPassword']);
            $router->post('/profile', [UserController::class, 'updateProfile']);
            $router->post('/profile/password', [UserController::class, 'changePassword']);
            $router->post('/settings', [SettingController::class, 'save']);
            $router->post('/settings/backup', [SettingController::class, 'backup']);
        });
    });
};
