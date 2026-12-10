<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Request;
use App\Http\Response;
use App\Services\DashboardService;
use App\Support\EstadoOrden;

/**
 * Controlador del panel: estadísticas y catálogo de estados.
 *
 * Rutas:
 *   GET /estadisticas -> resumen
 *   GET /estados      -> estados
 */
final class DashboardController
{
    private DashboardService $service;

    public function __construct()
    {
        $this->service = new DashboardService();
    }

    /** Totales y últimas órdenes para las tarjetas y el gráfico del panel. */
    public function resumen(Request $request, array $params = []): void
    {
        Response::success($this->service->resumen(), 'Resumen obtenido correctamente.');
    }

    /** Lista de estados válidos con su etiqueta y si están abiertos. */
    public function estados(Request $request, array $params = []): void
    {
        $estados = [];

        foreach (EstadoOrden::labels() as $valor => $label) {
            $estados[] = [
                'valor' => $valor,
                'label' => $label,
                'abierto' => EstadoOrden::isAbierto($valor),
            ];
        }

        Response::success($estados, 'Estados disponibles.');
    }
}
