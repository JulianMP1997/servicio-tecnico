<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Estados posibles de una orden de reparación y sus agrupaciones.
 *
 * Se centralizan acá para no repetir strings en servicios, modelos y
 * validaciones. Si mañana se agrega un estado nuevo, se toca solo este
 * archivo (y la columna ENUM de la base, si corresponde).
 */
final class EstadoOrden
{
    public const PENDIENTE = 'pendiente';
    public const EN_PROCESO = 'en_proceso';
    public const FINALIZADA = 'finalizada';

    // Estados que cuentan como "orden vigente" (el equipo está ocupado).
    public const ABIERTOS = [self::PENDIENTE, self::EN_PROCESO];

    // Todos los valores válidos, en orden de avance del flujo.
    public const TODOS = [self::PENDIENTE, self::EN_PROCESO, self::FINALIZADA];

    /** Nombres legibles para mostrar en la interfaz. */
    public static function labels(): array
    {
        return [
            self::PENDIENTE => 'Pendiente',
            self::EN_PROCESO => 'En proceso',
            self::FINALIZADA => 'Finalizada',
        ];
    }

    public static function isValid(string $estado): bool
    {
        return in_array($estado, self::TODOS, true);
    }

    public static function isAbierto(string $estado): bool
    {
        return in_array($estado, self::ABIERTOS, true);
    }

    public static function label(string $estado): string
    {
        return self::labels()[$estado] ?? $estado;
    }
}
