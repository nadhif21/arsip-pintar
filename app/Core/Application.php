<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\SecurityHeaders;
use App\Middleware\VerifyCsrfToken;

final class Application
{
    private static ?self $instance = null;

    private Router $router;

    private bool $booted = false;

    private function __construct()
    {
        $this->router = new Router();
    }

    public static function boot(): self
    {
        if (self::$instance instanceof self && self::$instance->booted) {
            return self::$instance;
        }

        $app = self::$instance ?? new self();
        $app->initialize();
        self::$instance = $app;

        return $app;
    }

    public static function getInstance(): self
    {
        return self::$instance ?? self::boot();
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function run(): void
    {
        $request = Request::capture();

        if ((bool) Config::get('security.force_https', false) && !$request->isSecure() && PHP_SAPI !== 'cli') {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
            $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
            Response::redirect('https://' . $host . $uri, 301)->send();
            return;
        }

        $response = $this->router->dispatch($request);
        $response->send();
    }

    private function initialize(): void
    {
        Config::load();

        date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));
        mb_internal_encoding('UTF-8');

        ExceptionHandler::register();

        $this->ensureStorage();
        Session::start();
        $this->registerMiddleware();
        $this->loadRoutes();

        $this->booted = true;
    }

    private function registerMiddleware(): void
    {
        $this->router->registerMiddleware('csrf', VerifyCsrfToken::class);
        $this->router->registerMiddleware('headers', SecurityHeaders::class);
        $this->router->registerMiddleware('auth', \App\Middleware\Authenticate::class);
        $this->router->registerMiddleware('guest', \App\Middleware\RedirectIfAuthenticated::class);
        $this->router->registerMiddleware('rate', \App\Middleware\RateLimit::class);
    }

    private function loadRoutes(): void
    {
        $router = $this->router;

        $web = require base_path('routes/web.php');
        $api = require base_path('routes/api.php');
        $admin = require base_path('routes/admin.php');

        if (is_callable($web)) {
            $web($router);
        }
        if (is_callable($api)) {
            $api($router);
        }
        if (is_callable($admin)) {
            $admin($router);
        }
    }

    private function ensureStorage(): void
    {
        $directories = [
            storage_path(),
            storage_path('logs'),
            storage_path('framework/sessions'),
            storage_path('framework/cache'),
            storage_path('temporary'),
        ];

        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                mkdir($directory, 0750, true);
            }
        }
    }
}
