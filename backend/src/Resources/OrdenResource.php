<?php

declare(strict_types=1);

namespace App\Resources;

use App\Models\OrdenReparacion;
use App\Support\EstadoOrden;

final class OrdenResource
{
    public static function make(OrdenReparacion $orden): array
    {
        $equipo = $orden->relationLoaded('equipo') ? $orden->equipo : null;
        $cliente = $equipo?->relationLoaded('cliente') ? $equipo->cliente : null;

        return [
            'id' => $orden->id,
            'codigo' => $orden->codigo,
            'equipo_id' => $orden->equipo_id,
            'fecha_ingreso' => $orden->fecha_ingreso?->format('Y-m-d'),
            'descripcion_problema' => $orden->descripcion_problema,
            'diagnostico' => $orden->diagnostico,
            'estado' => $orden->estado,
            'estado_label' => EstadoOrden::label($orden->estado),
            'fecha_finalizacion' => $orden->fecha_finalizacion?->toIso8601String(),
            'equipo' => $equipo !== null ? [
                'id' => $equipo->id,
                'tipo' => $equipo->tipo,
                'marca' => $equipo->marca,
                'modelo' => $equipo->modelo,
                'numero_serie' => $equipo->numero_serie,
            ] : null,
            'cliente' => $cliente !== null ? ClienteResource::summary($cliente) : null,
            'created_at' => $orden->created_at?->toIso8601String(),
            'updated_at' => $orden->updated_at?->toIso8601String(),
        ];
    }

    public static function summary(OrdenReparacion $orden): array
    {
        return [
            'id' => $orden->id,
            'codigo' => $orden->codigo,
            'estado' => $orden->estado,
            'estado_label' => EstadoOrden::label($orden->estado),
            'fecha_ingreso' => $orden->fecha_ingreso?->format('Y-m-d'),
        ];
    }
}
