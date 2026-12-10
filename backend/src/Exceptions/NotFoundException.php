<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Recurso inexistente (HTTP 404).
 * Se usa cuando el id no existe o no es válido.
 */
class NotFoundException extends HttpException
{
    public function __construct(string $message = 'El recurso solicitado no existe.')
    {
        parent::__construct($message, 404);
    }
}
