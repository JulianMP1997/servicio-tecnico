<?php

declare(strict_types=1);

namespace App\Exceptions;

class ValidationException extends HttpException
{
    public function __construct(array $errors, string $message = 'Los datos enviados no son válidos.')
    {
        parent::__construct($message, 422, $errors);
    }
}
