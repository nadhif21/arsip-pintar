<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Core\Logger;

final class ChatTimer
{
    private float $started;

    /** @var array<string, float> */
    private array $marks = [];

    public function __construct()
    {
        $this->started = hrtime(true) / 1e6;
        $this->marks['init'] = 0.0;
    }

    public function mark(string $stage): void
    {
        $this->marks[$stage] = round((hrtime(true) / 1e6) - $this->started, 2);
    }

    public function elapsed(string $stage): float
    {
        return $this->marks[$stage] ?? round((hrtime(true) / 1e6) - $this->started, 2);
    }

    /** @return array<string, float> */
    public function durations(): array
    {
        $ordered = ['init', 'conversation', 'context', 'retrieval', 'prompt', 'gemini', 'first_chunk', 'complete'];
        $previous = 0.0;
        $durations = [];
        foreach ($ordered as $stage) {
            if (!isset($this->marks[$stage])) {
                continue;
            }
            $durations[$stage . '_ms'] = round($this->marks[$stage] - $previous, 2);
            $previous = $this->marks[$stage];
        }
        $durations['total_ms'] = round((hrtime(true) / 1e6) - $this->started, 2);

        return $durations;
    }

    /** @param array<string, mixed> $meta */
    public function log(array $meta = []): void
    {
        Logger::info('chat.timing', array_merge($this->durations(), $meta));
    }
}
