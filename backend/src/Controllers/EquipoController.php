<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\Services\EquipoService;
use App\Support\Sanitizer;

final class EquipoController
{
    private EquipoService $service;

    public function __construct()
    {
        $this->service = new EquipoService();
    }

    public function index(Request $request, array $params = []): void
    {
        $equipos = $this->service->all([
            'search' => $request->query('search'),
            'cliente_id' => $request->query('cliente_id'),
            'disponible' => $request->query('disponible'),
        ]);

        Response::success($equipos, 'Equipos obtenidos correctamente.');
    }

    public function show(Request $request, array $params): void
    {
        Response::success($this->service->find($this->id($params)), 'Equipo obtenido correctamente.');
    }

    public function store(Request $request, array $params = []): void
    {
        $data = $request->all();
        Sanitizer::ensureObject($data);

        Response::created($this->service->create($data), 'Equipo registrado correctamente.');
    }

    public function update(Request $request, array $params): void
    {
        $data = $request->all();
        Sanitizer::ensureObject($data);

        Response::success($this->service->update($this->id($params), $data), 'Equipo actualizado correctamente.');
    }

    public function destroy(Request $request, array $params): void
    {
        $this->service->delete($this->id($params));
        Response::success(null, 'Equipo eliminado correctamente.');
    }

    private function id(array $params): int
    {
        $id = Sanitizer::integer($params['id'] ?? null);

        if ($id === null || $id < 1) {
            throw new NotFoundException('El equipo solicitado no existe.');
        }

        return $id;
    }
}
