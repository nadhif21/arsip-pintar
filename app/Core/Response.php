<?php

declare(strict_types=1);

namespace App\Core;

class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        protected string $content = '',
        protected int $status = 200,
        protected array $headers = []
    ) {
    }

    public static function make(string $content = '', int $status = 200, array $headers = []): self
    {
        return new self($content, $status, $headers);
    }

    public static function html(string $content, int $status = 200): self
    {
        return new self($content, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public static function json(array $data, int $status = 200): self
    {
        return new self(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            $status,
            ['Content-Type' => 'application/json; charset=UTF-8']
        );
    }

    public static function redirect(string $url, int $status = 302): self
    {
        return new self('', $status, ['Location' => $url]);
    }

    public static function download(string $absolutePath, string $downloadName, string $mime = 'application/octet-stream'): self
    {
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            throw new Exceptions\HttpException(404, 'Berkas tidak ditemukan.');
        }

        $safeName = str_replace(['"', "\r", "\n"], '', $downloadName);

        return new self('', 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) filesize($absolutePath),
            'Content-Disposition' => 'attachment; filename="' . $safeName . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'X-Accel-Buffering' => 'no',
            'X-Sendfile-Path' => $absolutePath,
        ]);
    }

    public function header(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function content(): string
    {
        return $this->content;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                if (in_array($name, ['X-Sendfile-Path', 'X-Sendfile-Start', 'X-Sendfile-End'], true)) {
                    continue;
                }
                header($name . ': ' . $value);
            }
        }

        if (isset($this->headers['X-Sendfile-Path'])) {
            $path = $this->headers['X-Sendfile-Path'];
            if (isset($this->headers['X-Sendfile-Start'], $this->headers['X-Sendfile-End'])) {
                $this->sendRange($path, (int) $this->headers['X-Sendfile-Start'], (int) $this->headers['X-Sendfile-End']);
                return;
            }
            readfile($path);
            return;
        }

        echo $this->content;
    }

    private function sendRange(string $path, int $start, int $end): void
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return;
        }
        fseek($handle, $start);
        $remaining = max(0, $end - $start + 1);
        while ($remaining > 0 && !feof($handle)) {
            $chunk = fread($handle, min(8192, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
        }
        fclose($handle);
    }
}
