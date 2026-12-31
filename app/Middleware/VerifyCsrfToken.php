<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use Closure;

final class VerifyCsrfToken
{
    public function handle(Request $request, Closure $next): Response
    {
        Csrf::validateRequest($request);

        return $next($request);
    }
}
