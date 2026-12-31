<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\HttpException;
use App\Core\Exceptions\ValidationException;
use Throwable;

final class ExceptionHandler
{
    public static function register(): void
    {
        error_reporting(E_ALL);
        ini_set('display_errors', Config::get('app.debug') ? '1' : '0');
        ini_set('log_errors', '1');

        set_exception_handler([self::class, 'handle']);
        set_error_handler([self::class, 'handleError']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    public static function handle(Throwable $exception): void
    {
        $status = $exception instanceof HttpException ? $exception->statusCode() : 500;
        $debug = (bool) Config::get('app.debug', false);

        Logger::error($exception->getMessage(), [
            'type' => $exception::class,
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'status' => $status,
        ]);

        if (PHP_SAPI === 'cli') {
            $output = $debug
                ? $exception::class . ': ' . $exception->getMessage() . PHP_EOL . $exception->getTraceAsString() . PHP_EOL
                : 'Terjadi kesalahan: ' . ($status >= 500 ? 'kesalahan internal.' : $exception->getMessage()) . PHP_EOL;
            fwrite(STDERR, $output);
            exit(1);
        }

        $request = Request::capture();
        $wantsJson = $request->wantsJson() || str_starts_with($request->path(), '/api');

        if ($wantsJson) {
            $payload = [
                'success' => false,
                'message' => $status >= 500 && !$debug ? 'Terjadi kesalahan internal.' : $exception->getMessage(),
            ];

            if ($exception instanceof ValidationException) {
                $payload['errors'] = $exception->errors();
            }

            if ($debug && $status >= 500) {
                $payload['debug'] = [
                    'type' => $exception::class,
                    'file' => $exception->getFile(),
                    'line' => $exception->getLine(),
                ];
            }

            Response::json($payload, $status)->send();
            return;
        }

        if ($exception instanceof ValidationException && !$wantsJson) {
            Session::flash('errors', $exception->errors());
            Session::flash('error', $exception->getMessage());
            $referer = (string) ($_SERVER['HTTP_REFERER'] ?? url('/'));
            Response::redirect($referer)->send();
            return;
        }

        $view = resource_path('views/errors/' . $status . '.php');
        if (!is_file($view)) {
            $view = resource_path('views/errors/500.php');
        }

        http_response_code($status);

        if (is_file($view)) {
            $message = $status >= 500 && !$debug ? 'Terjadi kesalahan internal.' : $exception->getMessage();
            $errors = $exception instanceof ValidationException ? $exception->errors() : [];
            require $view;
            return;
        }

        echo e($exception->getMessage());
    }

    public static function handleError(int $severity, string $message, string $file, int $line): bool
    {
        if (!(error_reporting() & $severity)) {
            return false;
        }

        throw new \ErrorException($message, 0, $severity, $file, $line);
    }

    public static function handleShutdown(): void
    {
        $error = error_get_last();
        if ($error === null) {
            return;
        }

        $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
        if (!in_array($error['type'], $fatal, true)) {
            return;
        }

        self::handle(new \ErrorException($error['message'], 0, $error['type'], $error['file'], $error['line']));
    }
}
