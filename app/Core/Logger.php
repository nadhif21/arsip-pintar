<?php

declare(strict_types=1);

namespace App\Core;

final class Logger
{
    private const LEVELS = [
        'debug' => 0,
        'info' => 1,
        'warning' => 2,
        'error' => 3,
    ];

    public static function debug(string $message, array $context = []): void
    {
        self::write('debug', $message, $context);
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('info', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::write('warning', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::write('error', $message, $context);
    }

    private static function write(string $level, string $message, array $context): void
    {
        $configured = strtolower((string) Config::get('app.log_level', 'debug'));
        $min = self::LEVELS[$configured] ?? 0;
        $current = self::LEVELS[$level] ?? 0;

        if ($current < $min) {
            return;
        }

        $directory = storage_path('logs');
        if (!is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $safeContext = self::redact($context);
        $line = sprintf(
            "[%s] %s: %s%s%s",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            $message,
            $safeContext === [] ? '' : ' ' . json_encode($safeContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            PHP_EOL
        );

        file_put_contents($directory . DIRECTORY_SEPARATOR . 'app-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }

    /** @param array<string, mixed> $context */
    private static function redact(array $context): array
    {
        $sensitive = ['password', 'password_confirmation', 'api_key', 'token', 'secret', 'authorization', 'csrf'];

        foreach ($context as $key => $value) {
            $normalized = strtolower((string) $key);
            foreach ($sensitive as $needle) {
                if (str_contains($normalized, $needle)) {
                    $context[$key] = '[redacted]';
                    continue 2;
                }
            }

            if (is_array($value)) {
                $context[$key] = self::redact($value);
            }
        }

        return $context;
    }
}
