<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\HttpException;
use Closure;

final class Router
{
    /** @var list<array{methods: list<string>, path: string, handler: mixed, middleware: list<string>, name: ?string}> */
    private array $routes = [];

    /** @var array<string, array{methods: list<string>, path: string, handler: mixed, middleware: list<string>, name: ?string}> */
    private array $named = [];

    /** @var list<string> */
    private array $groupMiddleware = [];

    private string $groupPrefix = '';

    /** @var array<string, class-string> */
    private array $middlewareMap = [];

    public function registerMiddleware(string $alias, string $class): void
    {
        $this->middlewareMap[$alias] = $class;
    }

    public function get(string $path, mixed $handler, array $middleware = [], ?string $name = null): void
    {
        $this->add(['GET'], $path, $handler, $middleware, $name);
    }

    public function post(string $path, mixed $handler, array $middleware = [], ?string $name = null): void
    {
        $this->add(['POST'], $path, $handler, $middleware, $name);
    }

    public function put(string $path, mixed $handler, array $middleware = [], ?string $name = null): void
    {
        $this->add(['PUT'], $path, $handler, $middleware, $name);
    }

    public function patch(string $path, mixed $handler, array $middleware = [], ?string $name = null): void
    {
        $this->add(['PATCH'], $path, $handler, $middleware, $name);
    }

    public function delete(string $path, mixed $handler, array $middleware = [], ?string $name = null): void
    {
        $this->add(['DELETE'], $path, $handler, $middleware, $name);
    }

    public function match(array $methods, string $path, mixed $handler, array $middleware = [], ?string $name = null): void
    {
        $this->add($methods, $path, $handler, $middleware, $name);
    }

    public function group(array $options, Closure $callback): void
    {
        $previousPrefix = $this->groupPrefix;
        $previousMiddleware = $this->groupMiddleware;

        $prefix = trim((string) ($options['prefix'] ?? ''), '/');
        $this->groupPrefix = trim($previousPrefix . '/' . $prefix, '/');
        $this->groupMiddleware = array_merge($previousMiddleware, $options['middleware'] ?? []);

        $callback($this);

        $this->groupPrefix = $previousPrefix;
        $this->groupMiddleware = $previousMiddleware;
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method();
        $path = $request->path();
        $allowed = [];

        foreach ($this->routes as $route) {
            $params = $this->matchPath($route['path'], $path);
            if ($params === null) {
                continue;
            }

            if (!in_array($method, $route['methods'], true) && !($method === 'HEAD' && in_array('GET', $route['methods'], true))) {
                $allowed = array_merge($allowed, $route['methods']);
                continue;
            }

            return $this->runRoute($route, $request, $params);
        }

        if ($allowed !== []) {
            throw new HttpException(405, 'Metode HTTP tidak diizinkan.');
        }

        throw new HttpException(404, 'Halaman tidak ditemukan.');
    }

    /** @return list<array{methods: list<string>, path: string, handler: mixed, middleware: list<string>, name: ?string}> */
    public function routes(): array
    {
        return $this->routes;
    }

    private function add(array $methods, string $path, mixed $handler, array $middleware, ?string $name): void
    {
        $fullPath = '/' . trim($this->groupPrefix . '/' . trim($path, '/'), '/');
        if ($fullPath !== '/') {
            $fullPath = rtrim($fullPath, '/') ?: '/';
        }

        $route = [
            'methods' => array_map('strtoupper', $methods),
            'path' => $fullPath === '//' ? '/' : $fullPath,
            'handler' => $handler,
            'middleware' => array_values(array_unique(array_merge($this->groupMiddleware, $middleware))),
            'name' => $name,
        ];

        $this->routes[] = $route;

        if ($name !== null) {
            $this->named[$name] = $route;
        }
    }

    /** @return array<string, string>|null */
    private function matchPath(string $routePath, string $requestPath): ?array
    {
        $pattern = preg_replace('#\{([A-Za-z_][A-Za-z0-9_]*):\.\+\}#', '(?P<$1>.+)', $routePath);
        $pattern = is_string($pattern)
            ? preg_replace('#\{([A-Za-z_][A-Za-z0-9_]*)\}#', '(?P<$1>[^/]+)', $pattern)
            : null;
        $pattern = is_string($pattern) ? '#^' . $pattern . '$#' : null;

        if (!is_string($pattern) || preg_match($pattern, $requestPath, $matches) !== 1) {
            return null;
        }

        $params = [];
        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $params[$key] = urldecode((string) $value);
            }
        }

        return $params;
    }

    /**
     * @param array{methods: list<string>, path: string, handler: mixed, middleware: list<string>, name: ?string} $route
     * @param array<string, string> $params
     */
    private function runRoute(array $route, Request $request, array $params): Response
    {
        $pipeline = array_reduce(
            array_reverse($route['middleware']),
            function (callable $next, string $alias): callable {
                return function (Request $request) use ($next, $alias): Response {
                    $class = $this->middlewareMap[$alias] ?? $alias;
                    if (!class_exists($class)) {
                        throw new HttpException(500, 'Middleware tidak terdaftar: ' . $alias);
                    }

                    $middleware = new $class();
                    if (!method_exists($middleware, 'handle')) {
                        throw new HttpException(500, 'Middleware tidak valid: ' . $alias);
                    }

                    return $middleware->handle($request, $next);
                };
            },
            function (Request $request) use ($route, $params): Response {
                return $this->invokeHandler($route['handler'], $request, $params);
            }
        );

        $result = $pipeline($request);

        return $result instanceof Response ? $result : Response::html((string) $result);
    }

    /**
     * @param array<string, string> $params
     */
    private function invokeHandler(mixed $handler, Request $request, array $params): Response
    {
        if ($handler instanceof Closure) {
            $result = $handler($request, $params);
            return $result instanceof Response ? $result : Response::html((string) $result);
        }

        if (is_array($handler) && count($handler) === 2) {
            [$class, $method] = $handler;
            $controller = new $class();
            $result = $controller->{$method}($request, $params);
            return $result instanceof Response ? $result : Response::html((string) $result);
        }

        throw new HttpException(500, 'Handler rute tidak valid.');
    }
}
