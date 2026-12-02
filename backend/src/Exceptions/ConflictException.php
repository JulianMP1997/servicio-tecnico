<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Conflicto con una regla de negocio (HTTP 409).
 */
class ConflictException extends HttpException
{
    public function __construct(string $message, ?array $errors = null)
    {
        parent::__construct($message, 409, $errors);
    }
}
