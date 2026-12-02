<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Cliente;
use App\Models\Equipo;
use App\Models\OrdenReparacion;
use App\Resources\OrdenResource;
use App\Support\EstadoOrden;

final class DashboardService
{
    public function resumen(): array
    {
        $conteoPorEstado = OrdenReparacion::query()
            ->selectRaw('estado, COUNT(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado')
            ->all();

        $porEstado = [];

        foreach (EstadoOrden::labels() as $estado => $label) {
            $porEstado[] = [
                'estado' => $estado,
                'label' => $label,
                'total' => (int) ($conteoPorEstado[$estado] ?? 0),
            ];
        }

        return [
            'clientes' => Cliente::query()->count(),
            'equipos' => Equipo::query()->count(),
            'ordenes_total' => OrdenReparacion::query()->count(),
            'ordenes_abiertas' => OrdenReparacion::query()->abiertas()->count(),
            'ordenes_finalizadas' => OrdenReparacion::query()->finalizadas()->count(),
            'equipos_con_orden_abierta' => Equipo::query()->whereHas('ordenAbierta')->count(),
            'por_estado' => $porEstado,
            'recientes' => OrdenReparacion::query()
                ->with('equipo.cliente')
                ->orderByDesc('id')
                ->limit(6)
                ->get()
                ->map(static fn (OrdenReparacion $orden): array => OrdenResource::make($orden))
                ->all(),
        ];
    }
}
