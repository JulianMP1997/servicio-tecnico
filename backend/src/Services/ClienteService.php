<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Cliente;
use App\Resources\ClienteResource;
use App\Support\Sanitizer;
use App\Support\Validator;
use Illuminate\Database\QueryException;

/**
 * Reglas de negocio de clientes.
 *
 * Capas del backend:
 *   Controlador -> valida forma de la petición y responde.
 *   Servicio    -> sanitiza, valida reglas y decide (acá está lo importante).
 *   Modelo      -> accede a la base de datos.
 *
 * Para agregar un campo nuevo a clientes, el orden es:
 *   1. Columna en la base (ALTER TABLE / schema.sql).
 *   2. $fillable en App\Models\Cliente.
 *   3. Sanitizer::map() + Validator en create() y update().
 *   4. ClienteResource::make() para que la API lo devuelva.
 */
final class ClienteService
{
    /**
     * Listado de clientes.
     * Agrega los contadores equipos_count y ordenes_abiertas_count que usa
     * la tabla del frontend.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(?string $search = null): array
    {
        $query = Cliente::query()->withCount(['equipos', 'ordenesAbiertas']);

        if ($search !== null && $search !== '') {
            // Búsqueda parcial e insensible a mayúsculas (según el collation).
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like): void {
                $q->where('nombre', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('telefono', 'like', $like);
            });
        }

        return $query
            ->orderBy('nombre')
            ->limit(300) // tope defensivo para no devolver tablas enormes
            ->get()
            ->map(static fn (Cliente $cliente): array => ClienteResource::make($cliente))
            ->all();
    }

    /**
     * Detalle de un cliente con sus equipos y la orden abierta de cada uno.
     */
    public function find(int $id): array
    {
        $cliente = Cliente::query()
            ->withCount(['equipos', 'ordenesAbiertas'])
            ->with([
                'equipos' => static function ($query): void {
                    $query->with(['ordenAbierta'])
                        ->withCount('ordenes')
                        ->orderBy('marca')
                        ->orderBy('modelo');
                },
            ])
            ->find($id);

        if ($cliente === null) {
            throw new NotFoundException('El cliente solicitado no existe.');
        }

        return ClienteResource::make($cliente, true);
    }

    /**
     * Alta de cliente.
     *
     * Pasos: limpiar datos -> validar -> guardar -> devolver el recurso.
     * El unique de email se valida dos veces: en PHP (mensaje claro) y en
     * la base (índice único), por si dos peticiones llegan a la vez.
     */
    public function create(array $input): array
    {
        $data = Sanitizer::map($input, [
            'nombre' => 'text',
            'email' => 'email',
            'telefono' => 'phone',
        ]);

        $validator = new Validator($data);
        $validator
            ->required('nombre', 'nombre')
            ->string('nombre', 'nombre', 2, 120)
            ->required('email', 'email')
            ->email('email')
            ->unique('email', 'email', Cliente::class, 'email', null, 'El email ya está registrado.')
            ->required('telefono', 'teléfono')
            ->phone('telefono');
        $validator->validate();

        try {
            $cliente = Cliente::create($data);
        } catch (QueryException $e) {
            // Carrera: otra petición insertó el mismo email entre la
            // validación y el INSERT. Se traduce a un 422 legible.
            if ($this->isDuplicate($e)) {
                throw new ValidationException(['email' => ['El email ya está registrado.']]);
            }

            throw $e;
        }

        return $this->find($cliente->id);
    }

    /**
     * Edición parcial: solo valida y actualiza los campos que vinieron.
     * Si no llega ningún campo conocido, responde 422.
     */
    public function update(int $id, array $input): array
    {
        $cliente = Cliente::query()->find($id);

        if ($cliente === null) {
            throw new NotFoundException('El cliente solicitado no existe.');
        }

        $data = Sanitizer::map($input, [
            'nombre' => 'text',
            'email' => 'email',
            'telefono' => 'phone',
        ]);

        if ($data === []) {
            throw new ValidationException(['body' => ['No se enviaron campos para actualizar.']]);
        }

        $validator = new Validator($data);

        // Cada bloque se ejecuta solo si el campo vino en la petición.
        // Así un PATCH con { "telefono": "..." } no exige el resto.
        if (array_key_exists('nombre', $data)) {
            $validator->required('nombre', 'nombre')->string('nombre', 'nombre', 2, 120);
        }

        if (array_key_exists('email', $data)) {
            $validator
                ->required('email', 'email')
                ->email('email')
                ->unique('email', 'email', Cliente::class, 'email', $id, 'El email ya está registrado.');
        }

        if (array_key_exists('telefono', $data)) {
            $validator->required('telefono', 'teléfono')->phone('telefono');
        }

        $validator->validate();

        try {
            $cliente->fill($data)->save();
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                throw new ValidationException(['email' => ['El email ya está registrado.']]);
            }

            throw $e;
        }

        return $this->find($cliente->id);
    }

    /**
     * Baja de cliente.
     *
     * Regla de negocio: no se puede borrar un cliente con equipos.
     * Se valida acá (409 amigable) y también en la FK de la base
     * (ON DELETE RESTRICT) como última barrera.
     */
    public function delete(int $id): void
    {
        $cliente = Cliente::query()->find($id);

        if ($cliente === null) {
            throw new NotFoundException('El cliente solicitado no existe.');
        }

        if ($cliente->equipos()->exists()) {
            throw new ConflictException(
                'No se puede eliminar el cliente porque tiene equipos registrados.',
                ['cliente' => ['Primero debe eliminar o reasignar sus equipos.']]
            );
        }

        $cliente->delete();
    }

    /** Código MySQL de violación de índice único (email repetido). */
    private function isDuplicate(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
}
