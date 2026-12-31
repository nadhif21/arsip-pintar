<?php

declare(strict_types=1);

namespace App\Core;

final class Session
{
    private static bool $started = false;

    public static function start(): void
    {
        if (self::$started || PHP_SAPI === 'cli') {
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;
            self::ageFlash();
            return;
        }

        $savePath = storage_path('framework/sessions');
        if (!is_dir($savePath)) {
            mkdir($savePath, 0750, true);
        }

        session_save_path($savePath);
        session_name((string) Config::get('security.session_name', 'arsip_pintar_session'));

        $lifetime = (int) Config::get('security.session_lifetime', 120) * 60;
        $secure = (bool) Config::get('security.session_secure', false);
        $httpOnly = (bool) Config::get('security.session_http_only', true);
        $sameSite = (string) Config::get('security.session_same_site', 'Lax');

        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path' => '/',
            'secure' => $secure,
            'httponly' => $httpOnly,
            'samesite' => $sameSite,
        ]);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', $httpOnly ? '1' : '0');
        ini_set('session.gc_maxlifetime', (string) $lifetime);

        session_start();
        self::$started = true;
        self::ageFlash();

        if (!isset($_SESSION['_initiated_at'])) {
            $_SESSION['_initiated_at'] = time();
        } elseif (time() - (int) $_SESSION['_initiated_at'] > 1800) {
            self::regenerate();
            $_SESSION['_initiated_at'] = time();
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, $_SESSION);
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash'][$key] = $value;
        $_SESSION['_flash_new'][$key] = true;
    }

    public static function getFlash(string $key, mixed $default = null): mixed
    {
        return $_SESSION['_flash'][$key] ?? $default;
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
            session_destroy();
        }

        self::$started = false;
    }

    public static function close(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public static function id(): string
    {
        return session_id() ?: '';
    }

    private static function ageFlash(): void
    {
        $flash = $_SESSION['_flash'] ?? [];
        $new = $_SESSION['_flash_new'] ?? [];

        foreach ($flash as $key => $value) {
            if (!isset($new[$key])) {
                unset($_SESSION['_flash'][$key]);
            }
        }

        $_SESSION['_flash_new'] = [];
    }
}
