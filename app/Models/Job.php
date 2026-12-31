<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Job extends Model
{
    protected string $table = 'jobs';

    /**
     * @param array<string, mixed> $payload
     */
    public function enqueue(string $queue, string $jobClass, array $payload = [], ?string $availableAt = null): int
    {
        $this->query(
            'INSERT INTO jobs (queue, job_class, payload, attempts, max_attempts, status, available_at, created_at)
             VALUES (:queue, :job_class, :payload, 0, :max_attempts, \'pending\', :available_at, :created_at)',
            [
                'queue' => $queue,
                'job_class' => $jobClass,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '{}',
                'max_attempts' => (int) config('queue.max_attempts', 3),
                'available_at' => $availableAt ?? date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s'),
            ]
        );

        return (int) $this->db()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function reserveNext(string $queue): ?array
    {
        $this->db()->beginTransaction();

        try {
            $job = $this->fetch(
                'SELECT * FROM jobs
                 WHERE queue = :queue
                   AND reserved_at IS NULL
                   AND cancelled_at IS NULL
                   AND available_at <= :now
                 ORDER BY id ASC
                 LIMIT 1
                 FOR UPDATE',
                [
                    'queue' => $queue,
                    'now' => date('Y-m-d H:i:s'),
                ]
            );

            if ($job === null) {
                $this->db()->commit();
                return null;
            }

            $this->query(
                'UPDATE jobs SET reserved_at = :reserved_at, attempts = attempts + 1, status = \'running\', started_at = :started_at WHERE id = :id',
                [
                    'reserved_at' => date('Y-m-d H:i:s'),
                    'started_at' => date('Y-m-d H:i:s'),
                    'id' => $job['id'],
                ]
            );

            $this->db()->commit();
            $job['attempts'] = (int) $job['attempts'] + 1;

            return $job;
        } catch (\Throwable $exception) {
            if ($this->db()->inTransaction()) {
                $this->db()->rollBack();
            }
            throw $exception;
        }
    }

    public function markDone(int $id): void
    {
        $this->query('DELETE FROM jobs WHERE id = :id', ['id' => $id]);
    }

    public function release(int $id, string $availableAt): void
    {
        $this->query(
            'UPDATE jobs SET reserved_at = NULL, status = \'pending\', available_at = :available_at WHERE id = :id',
            [
                'available_at' => $availableAt,
                'id' => $id,
            ]
        );
    }

    public function startRun(array $job): int
    {
        $this->query(
            'INSERT INTO job_runs (job_id, queue, job_class, status, attempts, payload, created_at, started_at)
             VALUES (:job_id, :queue, :job_class, \'running\', :attempts, :payload, :created_at, :started_at)',
            [
                'job_id' => $job['id'],
                'queue' => $job['queue'],
                'job_class' => $job['job_class'],
                'attempts' => $job['attempts'],
                'payload' => $job['payload'],
                'created_at' => date('Y-m-d H:i:s'),
                'started_at' => date('Y-m-d H:i:s'),
            ]
        );

        return (int) $this->db()->lastInsertId();
    }

    public function finishRun(int $id, string $status, ?string $error = null): void
    {
        $this->query(
            'UPDATE job_runs SET status = :status, error_message = :error_message, completed_at = :completed_at WHERE id = :id',
            [
                'status' => $status,
                'error_message' => $error,
                'completed_at' => date('Y-m-d H:i:s'),
                'id' => $id,
            ]
        );
    }

    public function recoverStale(int $seconds = 600): int
    {
        $cutoff = date('Y-m-d H:i:s', time() - max(60, $seconds));
        $statement = $this->db()->prepare(
            'UPDATE jobs
             SET reserved_at = NULL, status = \'pending\', available_at = :available_at
             WHERE reserved_at IS NOT NULL
               AND reserved_at < :cutoff
               AND cancelled_at IS NULL'
        );
        $statement->execute([
            'available_at' => date('Y-m-d H:i:s'),
            'cutoff' => $cutoff,
        ]);

        return $statement->rowCount();
    }

    public function fail(array $job, string $error): void
    {
        $this->query(
            'INSERT INTO failed_jobs (queue, job_class, payload, error, failed_at)
             VALUES (:queue, :job_class, :payload, :error, :failed_at)',
            [
                'queue' => $job['queue'],
                'job_class' => $job['job_class'],
                'payload' => $job['payload'],
                'error' => mb_substr($error, 0, 2000),
                'failed_at' => date('Y-m-d H:i:s'),
            ]
        );

        $this->markDone((int) $job['id']);
    }
}
