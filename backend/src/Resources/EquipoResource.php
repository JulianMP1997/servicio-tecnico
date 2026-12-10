<?php

declare(strict_types=1);

namespace App\Resources;

use App\Models\Equipo;

/**
 * Transforma un modelo Equipo en la respuesta de la API.
 *
 * Incluye:
 *   - datos propios del equipo,
 *   - el cliente resumido,
 *   - la orden abierta (si existe),
 *   - el total de órdenes.
 */
final class EquipoResource
{
    /**
     * @param bool $withOrdenes true incluye el historial completo de órdenes.
     */
    public static function make(Equipo $equipo, bool $withOrdenes = false): array
    {
        // La relación debe venir precargada con with('ordenAbierta').
        $abierta = $equipo->relationLoaded('ordenAbierta') ? $equipo->ordenAbierta : null;

        $data = [
            'id' => $equipo->id,
            'cliente_id' => $equipo->cliente_id,
            'tipo' => $equipo->tipo,
            'marca' => $equipo->marca,
            'modelo' => $equipo->modelo,
            'numero_serie' => $equipo->numero_serie,
            'cliente' => $equipo->relationLoaded('cliente') && $equipo->cliente !== null
                ? ClienteResource::summary($equipo->cliente)
                : null,
            'orden_abierta' => $abierta !== null ? OrdenResource::summary($abierta) : null,
            'ordenes_count' => (int) ($equipo->getAttribute('ordenes_count') ?? 0),
            'created_at' => $equipo->created_at?->toIso8601String(),
            'updated_at' => $equipo->updated_at?->toIso8601String(),
        ];

        if ($withOrdenes) {
            $data['ordenes'] = $equipo->relationLoaded('ordenes')
                ? $equipo->ordenes->map(
                    static fn ($orden): array => OrdenResource::make($orden)
                )->all()
                : [];
        }

        return $data;
    }
}
