<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\Services\ClienteService;
use App\Support\Sanitizer;

final class ClienteController
{
    private ClienteService $service;

    public function __construct()
    {
        $this->service = new ClienteService();
    }

    public function index(Request $request, array $params = []): void
    {
        $search = Sanitizer::text($request->query('search'));
        Response::success($this->service->all($search), 'Clientes obtenidos correctamente.');
    }

    public function show(Request $request, array $params): void
    {
        Response::success($this->service->find($this->id($params)), 'Cliente obtenido correctamente.');
    }

    public function store(Request $request, array $params = []): void
    {
        $data = $request->all();
        Sanitizer::ensureObject($data);

        Response::created($this->service->create($data), 'Cliente registrado correctamente.');
    }

    public function update(Request $request, array $params): void
    {
        $data = $request->all();
        Sanitizer::ensureObject($data);

        Response::success($this->service->update($this->id($params), $data), 'Cliente actualizado correctamente.');
    }

    public function destroy(Request $request, array $params): void
    {
        $this->service->delete($this->id($params));
        Response::success(null, 'Cliente eliminado correctamente.');
    }

    private function id(array $params): int
    {
        $id = Sanitizer::integer($params['id'] ?? null);

        if ($id === null || $id < 1) {
            throw new NotFoundException('El cliente solicitado no existe.');
        }

        return $id;
    }
}
