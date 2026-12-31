<?php

declare(strict_types=1);

namespace App\Services\Queue;

use App\Core\Database;

final class QueueKick
{
    public static function dispatch(): void
    {
        $lock = storage_path('framework/queue-kick.lock');
        if (is_file($lock) && (time() - (int) filemtime($lock)) < 8) {
            return;
        }
        @touch($lock);

        self::spawn();
    }

    public static function recoverStale(): void
    {
        $stale = (int) config('queue.stale_seconds', 180);
        (new \App\Models\Job())->recoverStale(max(90, min($stale, 180)));
    }

    public static function workPending(): void
    {
        self::recoverStale();
        if (self::hasPending()) {
            (new QueueService())->work('all');
        }
    }

    /**
     * Web requests must stay short. Hostinger/nginx often cut responses at ~60s.
     * Recover stale locks, then start the CLI worker when the host allows it.
     */
    public static function kickFromWeb(): void
    {
        self::recoverStale();
        if (self::hasPending()) {
            self::dispatch();
        }
    }

    public static function hasPending(): bool
    {
        $statement = Database::connection()->prepare(
            'SELECT COUNT(*) FROM jobs
             WHERE reserved_at IS NULL
               AND cancelled_at IS NULL
               AND available_at <= :now'
        );
        $statement->execute(['now' => date('Y-m-d H:i:s')]);

        return (int) $statement->fetchColumn() > 0;
    }

    private static function spawn(): void
    {
        $php = self::cliBinary();
        $script = base_path('cron/process-queue.php');
        if ($php === '' || !is_file($script)) {
            return;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            if (!shell_function_enabled('popen')) {
                return;
            }
            $command = 'cmd.exe /d /c start "" /B ' . escapeshellarg($php) . ' ' . escapeshellarg($script);
            $handle = @popen($command, 'r');
            if (is_resource($handle)) {
                pclose($handle);
            }

            return;
        }

        if (!shell_function_enabled('exec')) {
            return;
        }

        $command = escapeshellarg($php) . ' ' . escapeshellarg($script) . ' > /dev/null 2>&1 &';
        exec($command);
    }

    private static function cliBinary(): string
    {
        $binaryName = PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php';
        $candidates = [];

        if (defined('PHP_BINARY') && PHP_BINARY !== '') {
            $base = strtolower(basename(PHP_BINARY));
            if ($base === $binaryName || $base === 'php') {
                $candidates[] = PHP_BINARY;
            }
            $candidates[] = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . $binaryName;
        }

        $candidates[] = PHP_BINDIR . DIRECTORY_SEPARATOR . $binaryName;

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return defined('PHP_BINARY') ? PHP_BINARY : $binaryName;
    }
}
