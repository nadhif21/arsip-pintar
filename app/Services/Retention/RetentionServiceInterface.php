<?php

declare(strict_types=1);

namespace App\Services\Retention;

interface RetentionServiceInterface
{
    public function dueForReview(): array;
}
