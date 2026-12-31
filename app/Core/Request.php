<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    /** @param array<string, mixed> $query */
    /** @param array<string, mixed> $request */
    /** @param array<string, mixed> $server */
    /** @param array<string, mixed> $cookies */
    /** @param array<string, mixed> $files */
    public function __construct(
        private readonly array $query,
        private readonly array $request,
        private readonly array $server,
        private readonly array $cookies,
        private readonly array $files,
        private readonly string $rawBody
    ) {
    }

    public static function capture(): self
    {
        return new self(
            $_GET,
            $_POST,
            $_SERVER,
            $_COOKIE,
            $_FILES,
            file_get_contents('php://input') ?: ''
        );
    }

    public function method(): string
    {
        $method = strtoupper((string) ($this->server['REQUEST_METHOD'] ?? 'GET'));
        $override = $this->input('_method');

        if (is_string($override) && in_array(strtoupper($override), ['PUT', 'PATCH', 'DELETE'], true)) {
            return strtoupper($override);
        }

        return $method;
    }

    public function path(): string
    {
        $uri = (string) ($this->server['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = '/' . trim(str_replace('\\', '/', $path), '/');
        if ($path !== '/') {
            $path = rtrim($path, '/') ?: '/';
        }

        foreach ($this->basePathCandidates() as $base) {
            if ($base !== '' && $base !== '/' && ($path === $base || str_starts_with($path, $base . '/'))) {
                $path = substr($path, strlen($base)) ?: '/';
                break;
            }
        }

        $path = '/' . trim($path, '/');

        return $path === '/' ? '/' : (rtrim($path, '/') ?: '/');
    }

    /** @return list<string> */
    private function basePathCandidates(): array
    {
        $scriptName = str_replace('\\', '/', (string) ($this->server['SCRIPT_NAME'] ?? ''));
        $scriptDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
        $candidates = [];

        $appUrlPath = parse_url((string) Config::get('app.url', ''), PHP_URL_PATH);
        if (is_string($appUrlPath) && $appUrlPath !== '' && $appUrlPath !== '/') {
            $candidates[] = rtrim($appUrlPath, '/');
        }

        if ($scriptDir !== '' && $scriptDir !== '/') {
            $candidates[] = $scriptDir;
            if (str_ends_with($scriptDir, '/public')) {
                $parent = substr($scriptDir, 0, -7);
                $candidates[] = $parent === '' ? '/' : $parent;
            }
        }

        usort($candidates, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return array_values(array_unique($candidates));
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $json = $this->json();
        if (array_key_exists($key, $this->request)) {
            return $this->request[$key];
        }
        if (array_key_exists($key, $json)) {
            return $json[$key];
        }
        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }

        return $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_merge($this->query, $this->json(), $this->request);
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        $contentType = strtolower((string) ($this->server['CONTENT_TYPE'] ?? $this->server['HTTP_CONTENT_TYPE'] ?? ''));
        if (!str_contains($contentType, 'application/json') || $this->rawBody === '') {
            return [];
        }

        $decoded = json_decode($this->rawBody, true);

        return is_array($decoded) ? $decoded : [];
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function file(string $key): mixed
    {
        return $this->files[$key] ?? null;
    }

    /** @return array<string, mixed> */
    public function files(): array
    {
        return $this->files;
    }

    public function header(string $name, mixed $default = null): mixed
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if ($name === 'Content-Type') {
            return $this->server['CONTENT_TYPE'] ?? $this->server['HTTP_CONTENT_TYPE'] ?? $default;
        }

        return $this->server[$key] ?? $default;
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function isMethod(string $method): bool
    {
        return $this->method() === strtoupper($method);
    }

    public function wantsJson(): bool
    {
        $accept = strtolower((string) $this->header('Accept', ''));
        $requestedWith = strtolower((string) $this->header('X-Requested-With', ''));

        if ($requestedWith === 'xmlhttprequest') {
            return true;
        }

        if (str_contains($accept, 'text/html')) {
            return false;
        }

        return str_contains($accept, 'application/json');
    }

    public function isSecure(): bool
    {
        $https = $this->server['HTTPS'] ?? '';
        $forwarded = strtolower((string) ($this->server['HTTP_X_FORWARDED_PROTO'] ?? ''));

        return $https === 'on' || $https === '1' || $forwarded === 'https';
    }

    public function rawBody(): string
    {
        return $this->rawBody;
    }
}
