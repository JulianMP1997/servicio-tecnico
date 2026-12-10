<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\Services\OrdenService;
use App\Support\Sanitizer;

/**
 * Controlador de órdenes de reparación.
 *
 * Rutas (ver api/index.php):
 *   GET   /ordenes        -> index   (filtros: search, estado, cliente_id,
 *                                     cliente, abiertas=1)
 *   GET   /ordenes/{id}   -> show
 *   POST  /ordenes        -> store
 *   PUT   /ordenes/{id}   -> update
 *   PATCH /ordenes/{id}   -> update
 *
 * No hay destroy: las órdenes no se eliminan, se finalizan.
 */
final class OrdenController
{
    private OrdenService $service;

    public function __construct()
    {
        $this->service = new OrdenService();
    }

    /** Listado con filtros combinables. */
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

    /** Detalle de una orden con equipo y cliente. */
    public function show(Request $request, array $params): void
    {
        Response::success($this->service->find($this->id($params)), 'Orden de reparación obtenida correctamente.');
    }

    /** Alta: responde 201; el estado inicial es pendiente salvo indicación. */
    public function store(Request $request, array $params = []): void
    {
        $data = $request->all();
        Sanitizer::ensureObject($data);

        Response::created($this->service->create($data), 'Orden de reparación creada correctamente.');
    }

    /** Actualiza diagnóstico y/o estado (con las reglas de transición). */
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
