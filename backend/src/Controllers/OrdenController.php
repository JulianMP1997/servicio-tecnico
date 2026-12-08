<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\Services\OrdenService;
use App\Support\Sanitizer;

final class OrdenController
{
    private OrdenService $service;

    public function __construct()
    {
        $this->service = new OrdenService();
    }

    public function index(Request $request, array $params = []): void
    {
        $ordenes = $this->service->all([
            'search' => $request->query('search'),
            'estado' => $request->query('estado'),
            'cliente_id' => $request->query('cliente_id'),
            'cliente' => $request->query('cliente'),
            'abiertas' => $request->query('abiertas'),
        ]);

        Response::success($ordenes, 'Órdenes de reparación obtenidas correctamente.');
    }

    public function show(Request $request, array $params): void
    {
        Response::success($this->service->find($this->id($params)), 'Orden de reparación obtenida correctamente.');
    }

    public function store(Request $request, array $params = []): void
    {
        $data = $request->all();
        Sanitizer::ensureObject($data);

        Response::created($this->service->create($data), 'Orden de reparación creada correctamente.');
    }

    public function update(Request $request, array $params): void
    {
        $data = $request->all();
        Sanitizer::ensureObject($data);

        Response::success($this->service->update($this->id($params), $data), 'Orden de reparación actualizada correctamente.');
    }

    private function id(array $params): int
    {
        $id = Sanitizer::integer($params['id'] ?? null);

        if ($id === null || $id < 1) {
            throw new NotFoundException('La orden de reparación solicitada no existe.');
        }

        return $id;
    }
}
