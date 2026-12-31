<?php

declare(strict_types=1);

namespace App\Services\Queue;

use App\Core\Config;
use App\Core\Logger;
use App\Jobs\JobInterface;
use App\Models\Job;
use RuntimeException;

/**
 * Antrian berbasis MySQL yang diproses oleh cron.
 * Setiap pemanggilan dibatasi jumlah job dan durasi agar aman di shared hosting.
 */
final class QueueService
{
    public function __construct(private readonly Job $jobs = new Job())
    {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function push(string $jobClass, array $payload = [], string $queue = 'default'): int
    {
        if (!is_subclass_of($jobClass, JobInterface::class) && !in_array(JobInterface::class, class_implements($jobClass) ?: [], true)) {
            throw new RuntimeException('Kelas job harus mengimplementasikan JobInterface.');
        }

        return $this->jobs->enqueue($queue, $jobClass, $payload);
    }

    /**
     * @return array{processed: int, failed: int, elapsed: int}
     */
    public function work(string $queue = 'default'): array
    {
        if ($queue === 'all') {
            $totals = ['processed' => 0, 'failed' => 0, 'elapsed' => 0];
            foreach (['processing', 'preview', 'ocr', 'ai', 'default', 'retention', 'reports'] as $name) {
                $result = $this->work($name);
                $totals['processed'] += $result['processed'];
                $totals['failed'] += $result['failed'];
                $totals['elapsed'] += $result['elapsed'];
            }

            return $totals;
        }

        $this->jobs->recoverStale((int) Config::get('queue.stale_seconds', 600));

        $batch = max(1, (int) Config::get('queue.batch_size', 5));
        $maxSeconds = max(5, (int) Config::get('queue.max_seconds', 20));
        $started = time();
        $processed = 0;
        $failed = 0;

        for ($i = 0; $i < $batch; $i++) {
            if ((time() - $started) >= $maxSeconds) {
                break;
            }

            $job = $this->jobs->reserveNext($queue);
            if ($job === null) {
                break;
            }

            $runId = $this->jobs->startRun($job);
            try {
                if (!empty($job['cancelled_at'])) {
                    $this->jobs->markDone((int) $job['id']);
                    continue;
                }
                $this->run($job);
                $this->jobs->markDone((int) $job['id']);
                $this->jobs->finishRun($runId, 'done');
                $processed++;
            } catch (\Throwable $exception) {
                $failed++;
                Logger::error('Job gagal diproses.', [
                    'job_id' => $job['id'],
                    'job_class' => $job['job_class'],
                    'error' => $exception->getMessage(),
                ]);
                \App\Core\Database::reconnect();
                $this->jobs->finishRun($runId, 'failed', $exception->getMessage());

                $attempts = (int) $job['attempts'];
                $maxAttempts = (int) ($job['max_attempts'] ?? Config::get('queue.max_attempts', 3));
                $permanent = $exception instanceof \App\Jobs\PermanentJobException;

                if ($permanent || $attempts >= $maxAttempts) {
                    $this->jobs->fail($job, $exception->getMessage());
                } else {
                    $this->jobs->release((int) $job['id'], date('Y-m-d H:i:s', time() + 60));
                }
            }
        }

        return [
            'processed' => $processed,
            'failed' => $failed,
            'elapsed' => time() - $started,
        ];
    }

    /** @param array<string, mixed> $job */
    private function run(array $job): void
    {
        $class = (string) $job['job_class'];
        if (!class_exists($class)) {
            throw new RuntimeException('Kelas job tidak ditemukan.');
        }

        $instance = new $class();
        if (!$instance instanceof JobInterface) {
            throw new RuntimeException('Kelas job tidak valid.');
        }

        $payload = json_decode((string) $job['payload'], true);
        $instance->handle(is_array($payload) ? $payload : []);
    }
}
