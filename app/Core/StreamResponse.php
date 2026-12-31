<?php

declare(strict_types=1);

namespace App\Core;

final class StreamResponse extends Response
{
    /** @param callable():void $callback */
    public function __construct(private $callback, int $status = 200, array $headers = [])
    {
        parent::__construct('', $status, array_merge([
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ], $headers));
    }

    public function send(): void
    {
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        @ini_set('zlib.output_compression', '0');
        @ini_set('output_buffering', 'off');
        @ini_set('implicit_flush', '1');
        ob_implicit_flush(true);

        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                if ($name === 'X-Sendfile-Path') {
                    continue;
                }
                header($name . ': ' . $value);
            }
        }

        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        echo ':' . str_repeat(' ', 8192) . "\n\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();

        ($this->callback)();
    }
}
