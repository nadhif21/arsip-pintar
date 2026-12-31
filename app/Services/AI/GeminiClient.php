<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Core\Config;
use App\Core\Logger;
use RuntimeException;

/**
 * Integrasi Gemini di sisi server.
 * API key hanya dibaca dari environment dan tidak pernah dikirim ke peramban.
 */
final class GeminiClient implements AiClientInterface
{
    public function isConfigured(): bool
    {
        return (string) Config::get('gemini.api_key', '') !== '';
    }

    public function generate(string $prompt, array $options = []): array
    {
        $router = new ModelRouter();
        $task = (string) ($options['task'] ?? 'analysis');
        $model = (string) ($options['model'] ?? $router->forTask($task));

        if (!$this->isConfigured()) {
            return [
                'text' => '',
                'model' => $model,
                'configured' => false,
            ];
        }

        $timeout = (int) ($options['timeout'] ?? $router->timeoutFor($task));
        $maxTokens = (int) ($options['max_output_tokens'] ?? $router->maxTokensFor($task));
        $retries = (int) ($options['retries'] ?? (in_array($task, ['chat', 'chat_complex'], true) ? 1 : 3));

        try {
            $response = $this->generateWithModel($prompt, $maxTokens, $options, $model, $timeout, $retries);
        } catch (RuntimeException $exception) {
            $fallback = (string) Config::get('gemini.fallback_model', '');
            if ($fallback === '' || $fallback === $model || !$this->shouldFallback($exception)) {
                throw $exception;
            }
            Logger::error('Model Gemini utama gagal, memakai model cadangan.', ['model' => $model, 'fallback' => $fallback]);
            $model = $fallback;
            $response = $this->generateWithModel($prompt, $maxTokens, $options, $model, $timeout, 1);
        }

        $decoded = json_decode($response, true);
        $text = $this->extractText(is_array($decoded) ? $decoded : []);
        $finishReason = is_array($decoded) ? (string) ($decoded['candidates'][0]['finishReason'] ?? '') : '';

        if ($text === '') {
            Logger::error('Respons Gemini tidak berisi teks yang dapat digunakan.');
            throw new RuntimeException('Layanan AI mengembalikan respons kosong.');
        }

        return [
            'text' => $text,
            'model' => $model,
            'configured' => true,
            'finish_reason' => $finishReason,
            'usage' => $this->extractUsage(is_array($decoded) ? $decoded : []),
        ];
    }

    /**
     * @param callable(string):void $onToken
     * @param array<string, mixed> $options
     * @return array{text: string, model: string, cancelled: bool, usage: array<string, int>}
     */
    public function stream(string $prompt, callable $onToken, array $options = []): array
    {
        $router = new ModelRouter();
        $task = (string) ($options['task'] ?? 'chat');
        $model = (string) ($options['model'] ?? $router->forTask($task));

        if (!$this->isConfigured()) {
            throw new RuntimeException('GEMINI_API_KEY belum dikonfigurasi.');
        }

        $timeout = (int) ($options['timeout'] ?? $router->timeoutFor($task));
        $maxTokens = (int) ($options['max_output_tokens'] ?? $router->maxTokensFor($task));
        $payload = $this->payload($prompt, $maxTokens, $options, $model);

        $buffer = '';
        $text = '';
        $cancelled = false;
        $usage = ['input_tokens' => 0, 'output_tokens' => 0, 'total_tokens' => 0];
        $consume = function (string $chunk) use (&$buffer, &$text, &$cancelled, &$usage, $onToken): bool {
            if (connection_aborted()) {
                $cancelled = true;

                return false;
            }
            $buffer .= $chunk;
            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);
                if ($line === '' || !str_starts_with($line, 'data:')) {
                    continue;
                }
                $json = trim(substr($line, 5));
                if ($json === '' || $json === '[DONE]') {
                    continue;
                }
                $decoded = json_decode($json, true);
                if (!is_array($decoded)) {
                    continue;
                }
                $chunkUsage = $this->extractUsage($decoded);
                if (($chunkUsage['total_tokens'] ?? 0) > 0) {
                    $usage = $chunkUsage;
                }
                $piece = $this->extractText($decoded);
                if ($piece === '') {
                    continue;
                }
                $text .= $piece;
                $onToken($piece);
            }

            return true;
        };

        try {
            $this->streamRequest($this->endpoint($model, 'streamGenerateContent') . '&alt=sse', $payload, $timeout, $consume);
        } catch (RuntimeException $exception) {
            $fallback = (string) Config::get('gemini.fallback_model', '');
            if ($fallback === '' || $fallback === $model || !$this->shouldFallback($exception) || $text !== '') {
                throw $exception;
            }
            $model = $fallback;
            $buffer = '';
            $payload = $this->payload($prompt, $maxTokens, $options, $model);
            $this->streamRequest($this->endpoint($model, 'streamGenerateContent') . '&alt=sse', $payload, $timeout, $consume);
        }

        return [
            'text' => trim($text),
            'model' => $model,
            'cancelled' => $cancelled,
            'usage' => $usage,
        ];
    }

    /**
     * @return list<float>
     */
    public function embed(string $text): array
    {
        if (!$this->isConfigured()) {
            return [];
        }

        $model = (string) Config::get('gemini.embedding_model', 'gemini-embedding-001');
        $timeout = (int) Config::get('gemini.timeout', 60);
        $url = $this->endpoint($model, 'embedContent');
        $payload = json_encode([
            'content' => ['parts' => [['text' => mb_substr($text, 0, 8000)]]],
        ], JSON_UNESCAPED_UNICODE);

        try {
            $response = $this->requestWithRetry($url, (string) $payload, $timeout, 2);
            $decoded = json_decode($response, true);
            $values = $decoded['embedding']['values'] ?? [];

            return is_array($values) ? array_map('floatval', $values) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    private function generateWithModel(
        string $prompt,
        int $maxTokens,
        array $options,
        string $model,
        int $timeout,
        int $retries
    ): string {
        $payload = $this->payload($prompt, $maxTokens, $options, $model);

        try {
            return $this->requestWithRetry($this->endpoint($model, 'generateContent'), $payload, $timeout, $retries);
        } catch (RuntimeException $exception) {
            if (!$this->shouldRetryWithoutThinking($exception, $options)) {
                throw $exception;
            }
            Logger::error('Konfigurasi thinking Gemini ditolak, mencoba tanpa thinkingConfig.', ['model' => $model]);
            $retryOptions = $options;
            unset($retryOptions['thinking_budget'], $retryOptions['thinking_level']);
            $retryOptions['omit_thinking'] = true;
            $payload = $this->payload($prompt, $maxTokens, $retryOptions, $model);

            return $this->requestWithRetry($this->endpoint($model, 'generateContent'), $payload, $timeout, 1);
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    private function payload(string $prompt, int $maxTokens, array $options, string $model = ''): string
    {
        $generation = [
            'maxOutputTokens' => $maxTokens,
        ];
        if (!empty($options['json'])) {
            $generation['responseMimeType'] = 'application/json';
        }
        $thinking = $this->thinkingConfig($options, $model);
        if ($thinking !== null) {
            $generation['thinkingConfig'] = $thinking;
        }

        $parts = [['text' => $prompt]];
        $filePath = (string) ($options['file_path'] ?? '');
        $mime = (string) ($options['file_mime'] ?? '');
        if ($filePath !== '' && is_file($filePath) && $mime !== '') {
            $binary = (string) file_get_contents($filePath);
            if ($binary !== '') {
                $parts[] = [
                    'inlineData' => [
                        'mimeType' => $mime,
                        'data' => base64_encode($binary),
                    ],
                ];
            }
        }

        return (string) json_encode([
            'contents' => [
                ['parts' => $parts],
            ],
            'generationConfig' => $generation,
        ], JSON_UNESCAPED_UNICODE);
    }

    private function endpoint(string $model, string $method): string
    {
        $apiKey = (string) Config::get('gemini.api_key');
        $base = rtrim((string) Config::get('gemini.api_base'), '/');

        return $base . '/models/' . rawurlencode($model) . ':' . $method . '?key=' . rawurlencode($apiKey);
    }

    /**
     * @param array<string, mixed> $decoded
     * @return array{input_tokens: int, output_tokens: int, total_tokens: int}
     */
    private function extractUsage(array $decoded): array
    {
        $usage = $decoded['usageMetadata'] ?? [];
        if (!is_array($usage)) {
            return ['input_tokens' => 0, 'output_tokens' => 0, 'total_tokens' => 0];
        }

        return [
            'input_tokens' => (int) ($usage['promptTokenCount'] ?? 0),
            'output_tokens' => (int) ($usage['candidatesTokenCount'] ?? 0),
            'total_tokens' => (int) ($usage['totalTokenCount'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $decoded
     */
    private function extractText(array $decoded): string
    {
        $parts = $decoded['candidates'][0]['content']['parts'] ?? [];
        if (!is_array($parts)) {
            return '';
        }

        $text = '';
        foreach ($parts as $part) {
            if (is_array($part) && !empty($part['thought'])) {
                continue;
            }
            if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                $text .= $part['text'];
            }
        }

        return $text;
    }

    private function requestWithRetry(string $url, string $payload, int $timeout, int $retries): string
    {
        $attempts = 0;
        $last = null;
        $max = max(1, $retries);
        while ($attempts < $max) {
            $attempts++;
            try {
                return $this->request($url, $payload, $timeout);
            } catch (RuntimeException $exception) {
                $last = $exception;
                if ($attempts >= $max || !$this->isRetryable($exception)) {
                    break;
                }
                usleep(800000 * $attempts);
            }
        }

        throw $last ?? new RuntimeException('Layanan AI tidak dapat dihubungi.');
    }

    private function isRetryable(RuntimeException $exception): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, 'tidak dapat dihubungi')
            || str_contains($message, 'sibuk')
            || str_contains($message, 'batas permintaan');
    }

    private function shouldFallback(RuntimeException $exception): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, 'batas permintaan')
            || str_contains($message, 'sibuk')
            || str_contains($message, 'menolak permintaan')
            || str_contains($message, 'tidak dapat dihubungi');
    }

    /**
     * @param array<string, mixed> $options
     */
    private function shouldRetryWithoutThinking(RuntimeException $exception, array $options): bool
    {
        if (!empty($options['omit_thinking'])) {
            return false;
        }
        if (!array_key_exists('thinking_budget', $options) && !array_key_exists('thinking_level', $options)) {
            return false;
        }

        return str_contains($exception->getMessage(), 'menolak permintaan');
    }

    /**
     * Gemini 3 menolak thinkingBudget 0. Kirim thinkingLevel yang didukung, atau biarkan default model.
     *
     * @param array<string, mixed> $options
     * @return array<string, int|string>|null
     */
    private function thinkingConfig(array $options, string $model): ?array
    {
        if (!empty($options['omit_thinking'])) {
            return null;
        }

        $wantsThinking = array_key_exists('thinking_budget', $options) || array_key_exists('thinking_level', $options);
        if (!$wantsThinking) {
            return null;
        }

        if ($this->usesThinkingLevel($model)) {
            return ['thinkingLevel' => $this->thinkingLevelFor($model, $options)];
        }

        if (array_key_exists('thinking_budget', $options)) {
            return ['thinkingBudget' => (int) $options['thinking_budget']];
        }

        return null;
    }

    private function usesThinkingLevel(string $model): bool
    {
        return preg_match('/gemini-[3-9]/i', $model) === 1;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function thinkingLevelFor(string $model, array $options): string
    {
        $requested = strtoupper((string) ($options['thinking_level'] ?? ''));
        if (in_array($requested, ['MINIMAL', 'LOW', 'MEDIUM', 'HIGH'], true)) {
            return $requested;
        }

        $normalized = strtolower($model);
        if (str_contains($normalized, '3.7') || str_contains($normalized, '3.8') || str_contains($normalized, '3.1-pro')) {
            return 'LOW';
        }

        return 'MINIMAL';
    }

    private function request(string $url, string $payload, int $timeout): string
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Ekstensi cURL diperlukan untuk Gemini.');
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Tidak dapat menginisialisasi klien HTTP.');
        }

        $options = [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
        ];
        $caBundle = $this->caBundlePath();
        if ($caBundle !== null) {
            $options[CURLOPT_CAINFO] = $caBundle;
        }
        curl_setopt_array($handle, $options);

        $result = curl_exec($handle);
        $error = curl_error($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);

        if ($result === false || $status >= 400) {
            $decoded = json_decode((string) $result, true);
            $apiMessage = is_array($decoded) ? (string) ($decoded['error']['message'] ?? '') : '';
            Logger::error('Permintaan Gemini gagal.', ['status' => $status, 'error' => $error, 'api' => $apiMessage]);
            throw new RuntimeException($this->publicError($status, $apiMessage));
        }

        return (string) $result;
    }

    /**
     * @param callable(string):bool $onChunk
     */
    private function streamRequest(string $url, string $payload, int $timeout, callable $onChunk): void
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Ekstensi cURL diperlukan untuk Gemini.');
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Tidak dapat menginisialisasi klien HTTP.');
        }

        $status = 0;
        $errorBody = '';
        $options = [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_WRITEFUNCTION => static function ($curl, string $data) use (&$status, &$errorBody, $onChunk): int {
                $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
                if ($status >= 400) {
                    $errorBody .= $data;

                    return strlen($data);
                }
                $continue = $onChunk($data);

                return $continue ? strlen($data) : 0;
            },
        ];
        $caBundle = $this->caBundlePath();
        if ($caBundle !== null) {
            $options[CURLOPT_CAINFO] = $caBundle;
        }
        curl_setopt_array($handle, $options);
        $ok = curl_exec($handle);
        $error = curl_error($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);

        if ($ok === false && !connection_aborted()) {
            Logger::error('Streaming Gemini gagal.', ['status' => $status, 'error' => $error]);
            throw new RuntimeException($this->publicError($status, ''));
        }
        if ($status >= 400) {
            $decoded = json_decode($errorBody, true);
            $apiMessage = is_array($decoded) ? (string) ($decoded['error']['message'] ?? '') : '';
            Logger::error('Streaming Gemini ditolak.', ['status' => $status, 'api' => $apiMessage]);
            throw new RuntimeException($this->publicError($status, $apiMessage));
        }
    }

    private function publicError(int $status, string $apiMessage): string
    {
        if ($status === 429) {
            return 'Layanan AI sedang mencapai batas permintaan. Coba lagi nanti.';
        }
        if ($status === 503 || str_contains(mb_strtolower($apiMessage), 'high demand')) {
            return 'Layanan AI sedang sibuk. Coba lagi nanti.';
        }
        if ($status >= 400 && $apiMessage !== '') {
            return 'Layanan AI menolak permintaan.';
        }

        return 'Layanan AI tidak dapat dihubungi.';
    }

    private function caBundlePath(): ?string
    {
        $configured = (string) ini_get('curl.cainfo');
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }

        $candidates = [
            'F:/apps/laragon/etc/ssl/cacert.pem',
            base_path('storage/framework/cacert.pem'),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
