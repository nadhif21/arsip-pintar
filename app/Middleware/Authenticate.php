<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Exceptions\HttpException;
use App\Core\Request;
use App\Core\Response;
use Closure;

final class Authenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::check()) {
            if ($request->wantsJson() || str_starts_with($request->path(), '/api')) {
                throw new HttpException(401, 'Autentikasi diperlukan.');
            }

            return Response::redirect(url('/login'));
        }

        return $next($request);
    }
}
