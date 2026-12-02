<?php

declare(strict_types=1);

namespace App\Resources;

use App\Models\Cliente;

final class ClienteResource
{
    public static function make(Cliente $cliente, bool $withEquipos = false): array
    {
        $data = [
            'id' => $cliente->id,
            'nombre' => $cliente->nombre,
            'email' => $cliente->email,
            'telefono' => $cliente->telefono,
            'equipos_count' => (int) ($cliente->getAttribute('equipos_count') ?? 0),
            'ordenes_abiertas_count' => (int) ($cliente->getAttribute('ordenes_abiertas_count') ?? 0),
            'created_at' => $cliente->created_at?->toIso8601String(),
            'updated_at' => $cliente->updated_at?->toIso8601String(),
        ];

        if ($withEquipos) {
            $data['equipos'] = $cliente->relationLoaded('equipos')
                ? $cliente->equipos->map(
                    static fn ($equipo): array => EquipoResource::make($equipo, true)
                )->all()
                : [];
        }

        return $data;
    }

    public static function summary(Cliente $cliente): array
    {
        return [
            'id' => $cliente->id,
            'nombre' => $cliente->nombre,
            'email' => $cliente->email,
            'telefono' => $cliente->telefono,
        ];
    }
}
