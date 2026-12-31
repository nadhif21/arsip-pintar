<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\HttpException;

final class Csrf
{
    public static function token(): string
    {
        $key = (string) Config::get('security.csrf_session_key', '_csrf_token');
        $token = Session::get($key);

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::set($key, $token);
        }

        return $token;
    }

    public static function verify(?string $token): bool
    {
        if (!(bool) Config::get('security.csrf_enabled', true)) {
            return true;
        }

        $sessionToken = Session::get((string) Config::get('security.csrf_session_key', '_csrf_token'));

        return is_string($sessionToken)
            && is_string($token)
            && $token !== ''
            && hash_equals($sessionToken, $token);
    }

    public static function validateRequest(Request $request): void
    {
        if (!(bool) Config::get('security.csrf_enabled', true)) {
            return;
        }

        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        $field = (string) Config::get('security.csrf_field', '_csrf');
        $header = (string) Config::get('security.csrf_header', 'X-CSRF-TOKEN');
        $token = $request->input($field);
        if (!is_string($token) || $token === '') {
            $headerToken = $request->header($header);
            $token = is_string($headerToken) ? $headerToken : null;
        }

        if (!self::verify(is_string($token) ? $token : null)) {
            throw new HttpException(419, 'Sesi kedaluwarsa atau token CSRF tidak valid.');
        }
    }
}
