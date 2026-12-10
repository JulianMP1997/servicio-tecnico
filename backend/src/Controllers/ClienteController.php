<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\Services\ClienteService;
use App\Support\Sanitizer;

/**
 * Controlador de clientes.
 *
 * Responsabilidad: leer la petición, delegar en ClienteService y responder
 * con el envelope JSON. No contiene reglas de negocio ni consultas SQL.
 *
 * Rutas (ver api/index.php):
 *   GET    /clientes        -> index
 *   GET    /clientes/{id}   -> show
 *   POST   /clientes        -> store
 *   PUT    /clientes/{id}   -> update
 *   PATCH  /clientes/{id}   -> update
 *   DELETE /clientes/{id}   -> destroy
 */
final class ClienteController
{
    private ClienteService $service;

    public function __construct()
    {
        $this->service = new ClienteService();
    }

    /** Listado con búsqueda opcional por nombre, email o teléfono. */
    public function index(Request $request, array $params = []): void
    {
        $search = Sanitizer::text($request->query('search'));
        Response::success($this->service->all($search), 'Clientes obtenidos correctamente.');
    }

    /** Detalle de un cliente, incluyendo sus equipos. */
    public function show(Request $request, array $params): void
    {
        Response::success($this->service->find($this->id($params)), 'Cliente obtenido correctamente.');
    }

    /** Alta: responde 201 con el cliente creado. */
    public function store(Request $request, array $params = []): void
    {
        $data = $request->all();
        // Rechaza cuerpos que sean una lista JSON en vez de un objeto.
        Sanitizer::ensureObject($data);

        Response::created($this->service->create($data), 'Cliente registrado correctamente.');
    }

    /** Edición total o parcial (PUT y PATCH comparten este método). */
    public function update(Request $request, array $params): void
    {
        $data = $request->all();
        Sanitizer::ensureObject($data);

        Response::success($this->service->update($this->id($params), $data), 'Cliente actualizado correctamente.');
    }

    /** Baja. El servicio decide si hay conflicto (tiene equipos). */
    public function destroy(Request $request, array $params): void
    {
        $this->service->delete($this->id($params));
        Response::success(null, 'Cliente eliminado correctamente.');
    }

    /** Valida y convierte el {id} de la ruta. Si no sirve, responde 404. */
    private function id(array $params): int
    {
        $id = Sanitizer::integer($params['id'] ?? null);

        if ($id === null || $id < 1) {
            throw new NotFoundException('El cliente solicitado no existe.');
        }

        return $id;
    }
}
