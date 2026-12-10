<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Conflicto con una regla de negocio (HTTP 409).
 *
 * Ejemplos:
 *   - Borrar un cliente que tiene equipos.
 *   - Crear una segunda orden abierta para el mismo equipo.
 *   - Reabrir una orden finalizada.
 */
class ConflictException extends HttpException
{
    public function __construct(string $message, ?array $errors = null)
    {
        parent::__construct($message, 409, $errors);
    }
}
