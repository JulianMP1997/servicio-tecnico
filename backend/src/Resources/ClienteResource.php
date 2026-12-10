<?php

declare(strict_types=1);

namespace App\Resources;

use App\Models\Cliente;

/**
 * Transforma un modelo Cliente en el arreglo que devuelve la API.
 *
 * Hay dos variantes y es importante no confundirlas:
 *
 *   make()    -> respuesta completa del listado y del alta/edición.
 *                Si agregás un campo y querés que el formulario lo reciba,
 *                tiene que estar acá.
 *   summary() -> versión corta usada cuando el cliente aparece anidado
 *                dentro de un equipo o de una orden.
 */
final class ClienteResource
{
    /**
     * @param bool $withEquipos true incluye el arreglo de equipos del cliente.
     */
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

        // `equipos` solo se incluye si el servicio lo cargó con with('equipos').
        if ($withEquipos) {
            $data['equipos'] = $cliente->relationLoaded('equipos')
                ? $cliente->equipos->map(
                    static fn ($equipo): array => EquipoResource::make($equipo, true)
                )->all()
                : [];
        }

        return $data;
    }

    /**
     * Versión resumida para anidar dentro de equipos y órdenes.
     * No agregar acá datos pesados ni listados: mantenerla corta.
     */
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
