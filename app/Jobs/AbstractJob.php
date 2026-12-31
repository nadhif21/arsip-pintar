<?php

declare(strict_types=1);

namespace App\Jobs;

abstract class AbstractJob implements JobInterface
{
    public function queueName(): string
    {
        return 'default';
    }
}
