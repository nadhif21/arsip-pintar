<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

class ValidationException extends HttpException
{
    /** @param array<string, list<string>> $errors */
    public function __construct(
        private readonly array $errors,
        string $message = 'Data yang dikirim tidak valid.'
    ) {
        parent::__construct(422, $message);
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }
}
