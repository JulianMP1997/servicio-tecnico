<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Datos inválidos (HTTP 422).
 * $errors llega como ['campo' => ['mensaje', ...]] y el frontend lo usa
 * para pintar el error debajo de cada input.
 */
class ValidationException extends HttpException
{
    public function __construct(array $errors, string $message = 'Los datos enviados no son válidos.')
    {
        parent::__construct($message, 422, $errors);
    }
}
