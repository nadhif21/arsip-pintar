<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\Session;

require_once __DIR__ . '/icons.php';

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        $base = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);

        return $path === '' ? $base : $base . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
    }
}

if (!function_exists('config_path')) {
    function config_path(string $path = ''): string
    {
        return base_path('config' . ($path !== '' ? DIRECTORY_SEPARATOR . ltrim($path, '/\\') : ''));
    }
}

if (!function_exists('storage_path')) {
    function storage_path(string $path = ''): string
    {
        $configured = (string) Config::get('storage.root', 'storage');
        $root = str_starts_with($configured, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\\/]/', $configured) === 1
            ? $configured
            : base_path($configured);

        return $path === '' ? $root : $root . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
    }
}

if (!function_exists('resource_path')) {
    function resource_path(string $path = ''): string
    {
        return base_path('resources' . ($path !== '' ? DIRECTORY_SEPARATOR . ltrim($path, '/\\') : ''));
    }
}

if (!function_exists('public_path')) {
    function public_path(string $path = ''): string
    {
        return base_path('public' . ($path !== '' ? DIRECTORY_SEPARATOR . ltrim($path, '/\\') : ''));
    }
}

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        return Env::get($key, $default);
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return Config::get($key, $default);
    }
}

if (!function_exists('e')) {
    /**
     * Escape output HTML untuk mencegah XSS.
     */
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $path = '/' . ltrim($path, '/');
        $base = rtrim(app_base_url(), '/');

        return $path === '/' ? $base . '/' : $base . $path;
    }
}

if (!function_exists('app_base_url')) {
    function app_base_url(): string
    {
        if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
            $scheme = $https ? 'https' : 'http';
            $host = (string) $_SERVER['HTTP_HOST'];
            $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');

            if (str_ends_with($dir, '/public')) {
                $dir = substr($dir, 0, -7);
            }

            $basePath = ($dir === '' || $dir === '/' || $dir === '\\') ? '' : $dir;

            return $scheme . '://' . $host . $basePath;
        }

        return rtrim((string) Config::get('app.url', ''), '/');
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        $relative = ltrim($path, '/');
        $file = public_path('assets/' . $relative);
        $version = is_file($file) ? (string) filemtime($file) : '1';

        return url('assets/' . $relative) . '?v=' . $version;
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        $name = e((string) Config::get('security.csrf_field', '_csrf'));
        $token = e(Csrf::token());

        return '<input type="hidden" name="' . $name . '" value="' . $token . '">';
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): mixed
    {
        return Session::getFlash('_old.' . $key, $default);
    }
}

if (!function_exists('auth_user')) {
    function auth_user(): ?array
    {
        return \App\Core\Auth::user();
    }
}

if (!function_exists('can')) {
    function can(string $permission): bool
    {
        return \App\Core\Auth::can($permission);
    }
}

if (!function_exists('format_number')) {
    function format_number(int|float $value): string
    {
        return number_format((float) $value, 0, ',', '.');
    }
}

if (!function_exists('format_date')) {
    function format_date(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return '—';
        }
        $time = strtotime($value);
        if ($time === false) {
            return $value;
        }
        $months = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];

        return (int) date('j', $time) . ' ' . $months[(int) date('n', $time)] . ' ' . date('Y', $time);
    }
}

if (!function_exists('status_badge')) {
    function status_badge(string $status, ?string $label = null): string
    {
        $map = [
            'completed' => ['badge-success', 'Selesai'],
            'done' => ['badge-success', 'Selesai'],
            'verified' => ['badge-success', 'Terverifikasi'],
            'reviewed' => ['badge-success', 'Ditinjau'],
            'active' => ['badge-success', 'Aktif'],
            'manual' => ['badge-success', 'Diedit manual'],
            'needs_review' => ['badge-warning', 'Perlu ditinjau'],
            'pending' => ['badge-warning', 'Menunggu'],
            'queued' => ['badge-info', 'Menunggu pemrosesan'],
            'processing' => ['badge-info', 'Sedang diproses'],
            'waiting' => ['badge-info', 'Menunggu pemrosesan'],
            'uploaded' => ['badge-info', 'Menunggu pemrosesan'],
            'validating' => ['badge-info', 'Sedang diproses'],
            'extracting' => ['badge-info', 'Sedang diproses'],
            'ocr_processing' => ['badge-info', 'Sedang diproses'],
            'analyzing' => ['badge-info', 'Sedang diproses'],
            'metadata_generated' => ['badge-warning', 'Perlu ditinjau'],
            'indexing' => ['badge-info', 'Sedang diproses'],
            'failed' => ['badge-error', 'Perlu diproses ulang'],
            'cancelled' => ['badge-error', 'Perlu diproses ulang'],
            'reprocess' => ['badge-error', 'Perlu diproses ulang'],
            'missing' => ['', 'Tidak ditemukan'],
            'draft' => ['', 'Draf'],
            'archived' => ['badge-info', 'Diarsipkan'],
        ];
        [$class, $text] = $map[$status] ?? ['', $status];
        $text = $label ?? $text;

        return '<span class="badge ' . e($class) . '">' . e($text) . '</span>';
    }
}

if (!function_exists('document_list_action')) {
    /** @param array<string, mixed> $document */
    function document_list_action(array $document): array
    {
        $id = (int) ($document['id'] ?? 0);
        if (($document['status'] ?? '') === 'trash') {
            return ['href' => url('/documents/' . $id), 'label' => 'Lihat dokumen', 'primary' => true];
        }
        $status = (string) ($document['processing_status'] ?? '');
        if ((int) ($document['needs_review'] ?? 0) === 1 && $status === 'completed') {
            return ['href' => url('/documents/' . $id . '/review'), 'label' => 'Tinjau hasil', 'primary' => true];
        }
        if (in_array($status, ['failed', 'cancelled'], true)) {
            return ['href' => url('/documents/' . $id . '/processing'), 'label' => 'Lihat proses', 'primary' => true];
        }
        if ($status !== '' && $status !== 'completed') {
            return ['href' => url('/documents/' . $id . '/processing'), 'label' => 'Lihat proses', 'primary' => false];
        }

        return ['href' => url('/documents/' . $id), 'label' => 'Lihat dokumen', 'primary' => false];
    }
}

if (!function_exists('format_bytes')) {
    function format_bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $value = (float) $bytes;
        $index = 0;
        while ($value >= 1024 && $index < count($units) - 1) {
            $value /= 1024;
            $index++;
        }

        return number_format($value, $index === 0 ? 0 : 1, ',', '.') . ' ' . $units[$index];
    }
}

if (!function_exists('activity_label')) {
    function activity_label(string $action): string
    {
        $map = [
            'auth.login' => 'Masuk',
            'auth.logout' => 'Keluar',
            'documents.upload' => 'Mengunggah dokumen',
            'documents.update' => 'Memperbarui dokumen',
            'documents.download' => 'Mengunduh dokumen',
            'documents.delete' => 'Menghapus dokumen',
            'documents.restore' => 'Memulihkan dokumen',
            'documents.archive' => 'Mengarsipkan dokumen',
            'documents.status' => 'Mengubah status dokumen',
            'ocr.process' => 'Memindai dokumen',
            'ai.analyze' => 'Menganalisis dokumen',
            'ai.chat' => 'Bertanya ke Arsip Pintar AI',
            'users.create' => 'Menambah pengguna',
            'users.update' => 'Memperbarui pengguna',
            'settings.update' => 'Memperbarui pengaturan',
        ];

        return $map[$action] ?? str_replace(['.', '_'], ' ', $action);
    }
}

if (!function_exists('highlight_text')) {
    function highlight_text(string $text, string $query): string
    {
        $escaped = e($text);
        $query = trim($query);
        if ($query === '') {
            return $escaped;
        }

        $safe = preg_quote(e($query), '/');
        if ($safe === '') {
            return $escaped;
        }

        return (string) preg_replace('/(' . $safe . ')/iu', '<mark class="search-hit">$1</mark>', $escaped);
    }
}

if (!function_exists('file_type_label')) {
    function file_type_label(string $extension): string
    {
        $ext = strtoupper(trim($extension));

        return $ext !== '' ? $ext : 'BERKAS';
    }
}

if (!function_exists('processing_attention_count')) {
    function processing_attention_count(): int
    {
        try {
            return (new \App\Services\Dashboard\DashboardService())->attentionCount();
        } catch (Throwable) {
            return 0;
        }
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path, int $status = 302): never
    {
        header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)), true, $status);
        exit;
    }
}

if (!function_exists('shell_function_enabled')) {
    function shell_function_enabled(string $function): bool
    {
        if (!function_exists($function)) {
            return false;
        }

        $disabled = array_filter(array_map('trim', explode(',', (string) ini_get('disable_functions'))));

        return !in_array($function, $disabled, true);
    }
}

if (!function_exists('run_shell_command')) {
    /**
     * @param list<string> $output
     */
    function run_shell_command(string $command, array &$output = [], ?int &$code = null): bool
    {
        $output = [];
        $code = 1;
        if (!shell_function_enabled('exec')) {
            return false;
        }

        exec($command, $output, $code);

        return $code === 0;
    }
}
