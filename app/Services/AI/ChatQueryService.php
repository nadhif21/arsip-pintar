<?php

declare(strict_types=1);

namespace App\Services\AI;

final class ChatQueryService
{
    private const STOPWORDS = [
        'yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'pada', 'dengan', 'apa', 'isi', 'adalah',
        'ini', 'itu', 'atau', 'juga', 'ada', 'tidak', 'dalam', 'oleh', 'sebagai', 'the', 'a',
        'an', 'of', 'to', 'in', 'saya', 'anda', 'tolong', 'mohon', 'dong', 'ya', 'kah',
        'bagaimana', 'apakah', 'berapa', 'siapa', 'kapan', 'dimana', 'mana', 'sisi',
        'dari', 'buat', 'bisa', 'akan', 'sudah', 'lebih', 'agar',
    ];

    /** @var array<string, list<string>> */
    private const SYNONYMS = [
        'ikut' => ['peserta', 'hadir', 'kehadiran'],
        'orang' => ['peserta', 'nama'],
        'banyak' => ['jumlah', 'total'],
        'jumlah' => ['banyak', 'total', 'peserta'],
        'peserta' => ['orang', 'hadir', 'kehadiran'],
        'kegiatan' => ['acara', 'laporan', 'program'],
        'ringkas' => ['rangkum', 'ikhtisar'],
        'beda' => ['perbedaan', 'selisih'],
        'perbedaan' => ['banding', 'selisih'],
        'spesifikasi' => ['spek', 'rincian'],
        'lamaran' => ['surat', 'pelamar'],
        'wisuda' => ['form', 'kelulusan'],
        'tanggal' => ['hari', 'waktu', 'periode'],
        'nomor' => ['no', 'kode'],
        'versi' => ['revisi', 'perubahan'],
        'lama' => ['sebelumnya', 'awal'],
        'baru' => ['terbaru', 'revisi'],
    ];

    /**
     * @return array{
     *   intent: string,
     *   follow_up: bool,
     *   topic_shift: bool,
     *   complexity: string,
     *   needs_retrieval: bool,
     *   expand_archive: bool,
     *   needs_clarification: bool,
     *   clarification: string,
     *   compare_versions: bool
     * }
     */
    public function classify(string $question, bool $hasHistory): array
    {
        $text = mb_strtolower(trim($question));
        $followUp = $hasHistory && $this->isFollowUp($text);
        $topicShift = $hasHistory && !$followUp && $this->looksIndependent($text);
        $expandArchive = (bool) preg_match('/\b(seluruh arsip|semua dokumen|dokumen lain|arsip lain|selain dokumen ini)\b/u', $text);
        $compareVersions = (bool) preg_match('/\b(versi\s+(lama|baru|sebelumnya|awal|terbaru)|revisi|versi lama dan baru)\b/u', $text);

        if ($text === '' || preg_match('/^[?!.]+$/', $text) === 1) {
            return $this->result('unclear', $followUp, $topicShift, 'simple', false, $expandArchive, true, 'Pertanyaan belum jelas. Apa yang ingin Anda ketahui dari arsip?', $compareVersions);
        }

        if ($this->isGeneral($text) && !$this->mentionsDocument($text)) {
            return $this->result('general', false, $topicShift, 'simple', false, false, false, '', false);
        }

        if ($this->needsClarification($text, $hasHistory, $followUp)) {
            return $this->result('unclear', $followUp, $topicShift, 'simple', false, $expandArchive, true, $this->clarificationFor($text), $compareVersions);
        }

        if (preg_match('/\b(ringkas|rangkum|rangkuman|ikhtisar|summary)\b/u', $text) === 1) {
            return $this->result('summarize', $followUp, $topicShift, 'simple', true, $expandArchive, false, '', $compareVersions);
        }

        if (preg_match('/\b(bandingkan|perbandingan|perbedaan\w*|dibanding|versus|vs)\b/u', $text) === 1 || $compareVersions) {
            $expand = $expandArchive || (!$followUp && !$this->mentionsSpecificPair($text));

            return $this->result('compare', $followUp, $topicShift, 'complex', true, $expand, false, '', $compareVersions);
        }

        if (preg_match('/\b(analisis|analisa|telaah|evaluasi|tidak konsisten|bertentangan|kronologi)\b/u', $text) === 1) {
            return $this->result('analysis', $followUp, $topicShift, 'complex', true, $expandArchive, false, '', $compareVersions);
        }

        if (preg_match('/\b(jelaskan|pengertian|maksud|artinya)\b/u', $text) === 1) {
            return $this->result('explain', $followUp, $topicShift, $followUp ? 'simple' : 'complex', true, $expandArchive, false, '', $compareVersions);
        }

        if (preg_match('/\b(nomor|tanggal|jumlah|berapa|siapa|kapan|nik|nip|tahun|tabel)\b/u', $text) === 1) {
            return $this->result('extract', $followUp, $topicShift, 'simple', true, $expandArchive, false, '', $compareVersions);
        }

        if (preg_match('/\b(cari|temukan|carikan|ada dokumen)\b/u', $text) === 1) {
            return $this->result('lookup', $followUp, $topicShift, 'simple', true, $expandArchive, false, '', $compareVersions);
        }

        if ($followUp) {
            return $this->result('follow_up', true, false, 'simple', true, $expandArchive, false, '', $compareVersions);
        }

        if (mb_strlen($text) > 180 || substr_count($text, '?') > 1) {
            return $this->result('analysis', false, $topicShift, 'complex', true, $expandArchive, false, '', $compareVersions);
        }

        return $this->result('lookup', false, $topicShift, 'simple', true, $expandArchive, false, '', $compareVersions);
    }

    /**
     * @param list<array<string, mixed>> $history
     * @param array<string, mixed>|null $activeDocument
     * @param list<string> $selectedTitles
     */
    public function rewrite(string $question, array $history, ?array $activeDocument, array $selectedTitles = []): string
    {
        $question = trim($question);
        $classified = $this->classify($question, $history !== []);
        if (!$classified['needs_retrieval']) {
            return $question;
        }

        $anchors = [];
        $useActive = $activeDocument !== null && ($classified['follow_up'] || $this->refersToActiveDocument($question));
        if ($useActive && $activeDocument !== null) {
            $anchors[] = trim((string) ($activeDocument['title'] ?? ''));
            $anchors[] = trim((string) ($activeDocument['document_number'] ?? ''));
        }
        if ($classified['follow_up'] || $selectedTitles !== []) {
            foreach ($selectedTitles as $title) {
                $anchors[] = trim($title);
            }
        }

        $previousUser = '';
        $previousSources = [];
        foreach (array_reverse($history) as $message) {
            if ($previousUser === '' && ($message['role'] ?? '') === 'user') {
                $previousUser = trim((string) ($message['content'] ?? ''));
            }
            if ($previousSources === [] && ($message['role'] ?? '') === 'assistant') {
                foreach ($message['sources'] ?? [] as $source) {
                    $previousSources[] = trim((string) ($source['title'] ?? ''));
                    $previousSources[] = trim((string) ($source['document_number'] ?? ''));
                }
            }
            if ($previousUser !== '' && $previousSources !== []) {
                break;
            }
        }

        if ($classified['follow_up'] && !$classified['topic_shift']) {
            $anchors[] = $previousUser;
            $priorNeedles = array_merge($this->tokens($previousUser), $this->expandSynonyms($previousUser), $this->tokens($question), $this->expandSynonyms($question));
            foreach ($previousSources as $source) {
                if ($this->sourceOverlapsTopic($source, $priorNeedles)) {
                    $anchors[] = $source;
                }
            }
        }

        $extra = [];
        foreach ($anchors as $anchor) {
            if ($anchor === '' || mb_stripos($question, $anchor) !== false) {
                continue;
            }
            $extra[$anchor] = $anchor;
        }
        foreach ($this->expandSynonyms($question) as $synonym) {
            if (mb_stripos($question, $synonym) === false) {
                $extra[$synonym] = $synonym;
            }
        }

        if ($extra === []) {
            return $question;
        }

        return $question . ' ' . implode(' ', array_slice(array_values($extra), 0, 8));
    }

    /** @return list<string> */
    public function tokens(string $text): array
    {
        $parts = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [];
        $tokens = [];
        foreach ($parts as $part) {
            if ($part === '' || in_array($part, self::STOPWORDS, true)) {
                continue;
            }
            if (mb_strlen($part) < 2) {
                continue;
            }
            if (mb_strlen($part) === 2 && preg_match('/^\d+$/', $part) === 1) {
                continue;
            }
            $tokens[$part] = $part;
        }

        return array_values($tokens);
    }

    /** @return list<string> */
    public function expandSynonyms(string $text): array
    {
        $extra = [];
        foreach ($this->tokens($text) as $token) {
            foreach (self::SYNONYMS[$token] ?? [] as $synonym) {
                $extra[$synonym] = $synonym;
            }
        }

        return array_values($extra);
    }

    public function wantsSensitive(string $question): bool
    {
        return (bool) preg_match('/\b(nik|nomor induk|rekening|no\.?\s*rek|telepon|telp|hp|whatsapp|alamat lengkap|alamat rumah)\b/iu', $question);
    }

    public function requestedPage(string $question): ?int
    {
        $text = mb_strtolower($question);
        if (preg_match('/\bhalaman\s+(?:ke-?)?(\d+)\b/u', $text, $match) === 1) {
            return max(1, (int) $match[1]);
        }
        $words = [
            'pertama' => 1,
            'kesatu' => 1,
            'kedua' => 2,
            'ketiga' => 3,
            'keempat' => 4,
            'kelima' => 5,
        ];
        foreach ($words as $word => $page) {
            if (preg_match('/\bhalaman\s+' . $word . '\b/u', $text) === 1) {
                return $page;
            }
        }

        return null;
    }

    public function wantsLastPage(string $question): bool
    {
        return (bool) preg_match('/\bhalaman\s+terakhir\b/u', mb_strtolower($question));
    }

    /** @return list<string> */
    public function identifiers(string $text): array
    {
        preg_match_all('/\b(?:[A-Z]{2,}[- ]?\d[\w\/.-]*|\d{2,}[\/.-]\d[\w\/.-]*|\d{4}|[A-Z]{2,})\b/u', $text, $matches);

        return array_values(array_unique($matches[0] ?? []));
    }

    public function refersToActiveDocument(string $question): bool
    {
        return (bool) preg_match('/\b(dokumen ini|dokumen tersebut|halaman ini|file ini|berkas ini)\b/iu', $question);
    }

    /** @param list<string> $needles */
    private function sourceOverlapsTopic(string $source, array $needles): bool
    {
        $haystack = mb_strtolower($source);
        foreach ($needles as $needle) {
            $needle = mb_strtolower(trim($needle));
            if ($needle !== '' && mb_strlen($needle) >= 3 && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function isFollowUp(string $text): bool
    {
        if (preg_match('/\b(tersebut|tadi|sebelumnya|yang sama|dokumen itu|laporan itu|bagian sebelumnya|tahun lalu|lebih lanjut|lebih detail|dari sisi)\b/u', $text) === 1) {
            return true;
        }
        if (preg_match('/\b(perbedaannya|perbandingannya|spesifikasinya|maksudnya|isinya|jumlahnya|tanggalnya|nomornya)\b/u', $text) === 1) {
            return true;
        }
        if (preg_match('/\b(nya|itu|ini)\b/u', $text) === 1 && mb_strlen($text) <= 90) {
            return true;
        }
        if (preg_match('/\b\w+nya\b/u', $text) === 1 && mb_strlen($text) <= 80) {
            return true;
        }
        if (mb_strlen($text) <= 48 && preg_match('/^(berapa|siapa|kapan|dimana|bagaimana|lalu|terus|dan)\b/u', $text) === 1) {
            return true;
        }

        return false;
    }

    private function looksIndependent(string $text): bool
    {
        return mb_strlen($text) >= 24 && preg_match('/\b(laporan|surat|dokumen|kontrak|form|curriculum|penghapusan)\b/u', $text) === 1;
    }

    private function isGeneral(string $text): bool
    {
        if (preg_match('/^(halo|hai|hello|selamat (pagi|siang|sore|malam)|terima kasih|makasih|siapa kamu|apa itu arsip pintar|bantuan|help)\b/u', $text) === 1) {
            return true;
        }
        if (preg_match('/^(apa itu|apakah|jelaskan|pengertian)\s+(?!.*\b(dokumen|arsip|laporan|surat|halaman|kontrak|file)\b).{3,80}$/u', $text) === 1) {
            return true;
        }

        return false;
    }

    private function mentionsDocument(string $text): bool
    {
        return (bool) preg_match('/\b(dokumen|arsip|laporan|surat|halaman|kontrak)\b/u', $text);
    }

    private function mentionsSpecificPair(string $text): bool
    {
        return (bool) preg_match('/\b(dan|dengan|versus|vs)\b/u', $text) && mb_strlen($text) > 28;
    }

    private function needsClarification(string $text, bool $hasHistory, bool $followUp): bool
    {
        if (preg_match('/^(bandingkan|bandingkan dua dokumen|bandingkan dokumen|perbandingan dokumen)[\s?]*$/u', $text) === 1) {
            return true;
        }
        if (!$hasHistory && !$followUp && preg_match('/\b(dokumen itu|yang tadi|yang itu)\b/u', $text) === 1) {
            return true;
        }

        return false;
    }

    private function clarificationFor(string $text): string
    {
        if (preg_match('/banding/u', $text) === 1) {
            return 'Dokumen mana yang ingin dibandingkan? Sebutkan dua judul dokumen, atau pilih dokumen di konteks percakapan.';
        }

        return 'Dokumen mana yang Anda maksud? Sebutkan judul atau nomor dokumennya.';
    }

    /**
     * @return array{
     *   intent: string,
     *   follow_up: bool,
     *   topic_shift: bool,
     *   complexity: string,
     *   needs_retrieval: bool,
     *   expand_archive: bool,
     *   needs_clarification: bool,
     *   clarification: string,
     *   compare_versions: bool
     * }
     */
    private function result(
        string $intent,
        bool $followUp,
        bool $topicShift,
        string $complexity,
        bool $needsRetrieval,
        bool $expandArchive,
        bool $needsClarification,
        string $clarification,
        bool $compareVersions
    ): array {
        return [
            'intent' => $intent,
            'follow_up' => $followUp,
            'topic_shift' => $topicShift,
            'complexity' => $complexity,
            'needs_retrieval' => $needsRetrieval,
            'expand_archive' => $expandArchive,
            'needs_clarification' => $needsClarification,
            'clarification' => $clarification,
            'compare_versions' => $compareVersions,
        ];
    }
}
