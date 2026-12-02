<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Request;
use App\Http\Response;
use App\Services\DashboardService;
use App\Support\EstadoOrden;

final class DashboardController
{
    private DashboardService $service;

    public function __construct()
    {
        $this->service = new DashboardService();
    }

    public function resumen(Request $request, array $params = []): void
    {
        Response::success($this->service->resumen(), 'Resumen obtenido correctamente.');
    }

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
