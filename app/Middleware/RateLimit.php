<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Exceptions\HttpException;
use App\Core\Request;
use App\Core\Response;
use Closure;

final class RateLimit
{
    public function handle(Request $request, Closure $next): Response
    {
        $limit = (int) config('security.rate_limit_per_minute', 40);
        $window = 60;
        $identity = (string) (Auth::id() ?? $request->ip());
        $bucket = preg_replace('/[^a-zA-Z0-9._-]/', '_', $request->path()) ?: 'request';
        $file = storage_path('framework/cache/rate-' . sha1($identity . '|' . $bucket) . '.json');
        $now = time();
        $hits = [];

        if (is_file($file)) {
            $decoded = json_decode((string) file_get_contents($file), true);
            if (is_array($decoded)) {
                foreach ($decoded as $stamp) {
                    if (is_int($stamp) && ($now - $stamp) < $window) {
                        $hits[] = $stamp;
                    }
                }
            }
        }

        if (count($hits) >= $limit) {
            throw new HttpException(429, 'Terlalu banyak permintaan. Coba lagi nanti.');
        }

        $hits[] = $now;
        $directory = dirname($file);
        if (!is_dir($directory)) {
            mkdir($directory, 0750, true);
        }
        file_put_contents($file, json_encode($hits), LOCK_EX);

        return $next($request);
    }
}
