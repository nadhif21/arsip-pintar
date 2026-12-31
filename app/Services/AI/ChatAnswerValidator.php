<?php

declare(strict_types=1);

namespace App\Services\AI;

final class ChatAnswerValidator
{
    /**
     * @param list<array<string, mixed>> $sources
     * @param array<string, mixed> $intent
     * @return array{answer: string, sources: list<array<string, mixed>>, basis: string, unsupported: int}
     */
    public function validate(string $answer, array $sources, array $intent): array
    {
        $answer = trim($answer);
        $intentName = (string) ($intent['intent'] ?? 'lookup');
        $cited = $this->citedIndexes($answer);
        $valid = [];
        foreach ($sources as $index => $source) {
            $valid[$index + 1] = $source;
        }

        $unsupported = 0;
        $answer = preg_replace_callback('/\[(\d+(?:\s*,\s*\d+)*)\]/', static function (array $match) use ($valid, &$unsupported): string {
            $kept = [];
            foreach (preg_split('/\s*,\s*/', $match[1]) ?: [] as $part) {
                $n = (int) $part;
                if (isset($valid[$n])) {
                    $kept[] = (string) $n;
                } else {
                    $unsupported++;
                }
            }

            return $kept === [] ? '' : '[' . implode(', ', $kept) . ']';
        }, $answer) ?? $answer;

        $used = [];
        if ($cited !== []) {
            foreach ($cited as $n) {
                if (isset($valid[$n])) {
                    $used[] = $valid[$n];
                }
            }
        } elseif ($intentName !== 'general' && $sources !== []) {
            $used = $sources;
        }

        $notFound = preg_match('/\b(tidak ditemukan|tidak tersedia|tidak ada informasi|tidak memuat|belum tersedia)\b/iu', $answer) === 1;
        $ocrLimit = preg_match('/\b(pindaian|ocr|kualitas teks|teks kosong)\b/iu', $answer) === 1;
        if ($intentName === 'general' || ($notFound && !$ocrLimit && $cited === [])) {
            $used = [];
        }

        $basis = 'general';
        if ($used !== [] && $intentName !== 'general') {
            $basis = preg_match('/\b(umumnya|secara umum|pengetahuan umum)\b/iu', $answer) === 1 ? 'mixed' : 'archive';
        } elseif ($used !== []) {
            $basis = 'mixed';
        }

        if ($used !== [] && $cited === [] && $intentName !== 'general' && !str_contains($answer, '[')) {
            $refs = [];
            foreach ($used as $index => $source) {
                $refs[] = '[' . ($index + 1) . ']';
            }
            $answer .= "\n\nSumber: " . implode(' ', $refs);
        }

        return [
            'answer' => trim($answer),
            'sources' => array_values($used),
            'basis' => $basis,
            'unsupported' => $unsupported,
        ];
    }

    /** @return list<int> */
    public function citedIndexes(string $answer): array
    {
        preg_match_all('/\[(\d+)\]/', $answer, $matches);
        $ids = [];
        foreach ($matches[1] ?? [] as $value) {
            $ids[(int) $value] = (int) $value;
        }

        return array_values($ids);
    }
}
