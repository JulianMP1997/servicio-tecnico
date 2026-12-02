<?php

declare(strict_types=1);

namespace App\Support;

final class EstadoOrden
{
    public const PENDIENTE = 'pendiente';
    public const EN_PROCESO = 'en_proceso';
    public const FINALIZADA = 'finalizada';

    public const ABIERTOS = [self::PENDIENTE, self::EN_PROCESO];
    public const TODOS = [self::PENDIENTE, self::EN_PROCESO, self::FINALIZADA];

    /** @return array<string, string> */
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
