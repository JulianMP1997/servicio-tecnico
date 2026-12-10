<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Excepción HTTP base. El front controller la transforma en una respuesta JSON.
 *
 * Las subclases (NotFoundException, ValidationException, ConflictException)
 * solo fijan el código HTTP y, en algunos casos, los errores por campo.
 */
class HttpException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $statusCode = 400,
        private readonly ?array $errors = null
    ) {
        parent::__construct($message);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function errors(): ?array
    {
        return $this->errors;
    }
}
