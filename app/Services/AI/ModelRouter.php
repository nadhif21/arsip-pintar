<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Core\Config;

final class ModelRouter
{
    public function forTask(string $task): string
    {
        return match ($task) {
            'chat' => (string) Config::get('gemini.chat_model', Config::get('gemini.model', 'gemini-3.5-flash-lite')),
            'chat_complex' => (string) Config::get('gemini.chat_complex_model', Config::get('gemini.analysis_model', Config::get('gemini.model', 'gemini-3.5-flash'))),
            'summary' => (string) Config::get('gemini.summary_model', Config::get('gemini.chat_model', 'gemini-3.5-flash-lite')),
            'analysis', 'metadata' => (string) Config::get('gemini.analysis_model', Config::get('gemini.model', 'gemini-3.5-flash')),
            default => (string) Config::get('gemini.model', 'gemini-3.5-flash'),
        };
    }

    public function timeoutFor(string $task): int
    {
        if (in_array($task, ['chat', 'chat_complex', 'summary'], true)) {
            return (int) Config::get('gemini.chat_timeout', 25);
        }

        return (int) Config::get('gemini.timeout', 60);
    }

    public function maxTokensFor(string $task): int
    {
        if ($task === 'chat') {
            return (int) Config::get('gemini.chat_max_output_tokens', 768);
        }
        if ($task === 'chat_complex') {
            return (int) Config::get('gemini.max_output_tokens', 2048);
        }

        return (int) Config::get('gemini.max_output_tokens', 2048);
    }
}
