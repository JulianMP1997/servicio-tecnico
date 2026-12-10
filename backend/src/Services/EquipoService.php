<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Cliente;
use App\Models\Equipo;
use App\Resources\EquipoResource;
use App\Support\EstadoOrden;
use App\Support\Sanitizer;
use App\Support\Validator;
use Illuminate\Database\QueryException;

/**
 * Reglas de negocio de equipos.
 *
 * Puntos clave:
 *   - El cliente indicado debe existir (exists).
 *   - El número de serie es único.
 *   - No se puede borrar un equipo con órdenes asociadas.
 *
 * Filtros del listado:
 *   search      -> tipo, marca, modelo, serie o datos del cliente.
 *   cliente_id  -> equipos de un cliente puntual.
 *   disponible  -> solo equipos sin orden abierta (disponible=1).
 */
final class EquipoService
{
    /**
     * Listado de equipos con cliente y orden abierta precargados.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function all(array $filters = []): array
    {
        // Sanitizar los filtros evita inyección y valores raros.
        $search = Sanitizer::text($filters['search'] ?? null);
        $clienteId = Sanitizer::integer($filters['cliente_id'] ?? null);
        $disponible = (string) ($filters['disponible'] ?? '') === '1';

        $query = Equipo::query()
            ->with(['cliente', 'ordenAbierta']) // evita consultas N+1
            ->withCount('ordenes');

        if ($clienteId !== null) {
            $query->where('cliente_id', $clienteId);
        }

        if ($search !== null && $search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like): void {
                $q->where('tipo', 'like', $like)
                    ->orWhere('marca', 'like', $like)
                    ->orWhere('modelo', 'like', $like)
                    ->orWhere('numero_serie', 'like', $like)
                    ->orWhereHas('cliente', function ($cliente) use ($like): void {
                        $cliente->where('nombre', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        if ($disponible) {
            // Equipos que NO tienen ninguna orden en estado abierto.
            $query->whereDoesntHave('ordenes', function ($orden): void {
                $orden->whereIn('estado', EstadoOrden::ABIERTOS);
            });
        }

        return $query
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->map(static fn (Equipo $equipo): array => EquipoResource::make($equipo))
            ->all();
    }

    /** Detalle del equipo con cliente, orden abierta e historial completo. */
    public function find(int $id): array
    {
        $equipo = Equipo::query()
            ->with([
                'cliente',
                'ordenAbierta',
                'ordenes' => static function ($query): void {
                    $query->with('equipo.cliente')->orderByDesc('fecha_ingreso')->orderByDesc('id');
                },
            ])
            ->withCount('ordenes')
            ->find($id);

        if ($equipo === null) {
            throw new NotFoundException('El equipo solicitado no existe.');
        }

        return EquipoResource::make($equipo, true);
    }

    /**
     * Alta de equipo.
     * Valida que el cliente exista y que el número de serie no esté repetido.
     */
    public function create(array $input): array
    {
        $data = Sanitizer::map($input, [
            'cliente_id' => 'integer',
            'tipo' => 'text',
            'marca' => 'text',
            'modelo' => 'text',
            'numero_serie' => 'text',
        ]);

        $validator = new Validator($data);
        $validator
            ->required('cliente_id', 'cliente')
            ->integer('cliente_id', 'cliente')
            ->exists('cliente_id', 'cliente', Cliente::class, 'id', 'El cliente indicado no existe.')
            ->required('tipo', 'tipo de equipo')
            ->string('tipo', 'tipo de equipo', 2, 50)
            ->required('marca', 'marca')
            ->string('marca', 'marca', 1, 80)
            ->required('modelo', 'modelo')
            ->string('modelo', 'modelo', 1, 80)
            ->required('numero_serie', 'número de serie')
            ->string('numero_serie', 'número de serie', 2, 100)
            ->unique(
                'numero_serie',
                'número de serie',
                Equipo::class,
                'numero_serie',
                null,
                'El número de serie ya está registrado.'
            );
        $validator->validate();

        try {
            $equipo = Equipo::create($data);
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                throw new ValidationException(['numero_serie' => ['El número de serie ya está registrado.']]);
            }

            throw $e;
        }

        return $this->find($equipo->id);
    }

    /**
     * Edición parcial: solo valida los campos presentes.
     * El unique de numero_serie excluye el id propio ($id).
     */
    public function update(int $id, array $input): array
    {
        $equipo = Equipo::query()->find($id);

        if ($equipo === null) {
            throw new NotFoundException('El equipo solicitado no existe.');
        }

        $data = Sanitizer::map($input, [
            'cliente_id' => 'integer',
            'tipo' => 'text',
            'marca' => 'text',
            'modelo' => 'text',
            'numero_serie' => 'text',
        ]);

        if ($data === []) {
            throw new ValidationException(['body' => ['No se enviaron campos para actualizar.']]);
        }

        $validator = new Validator($data);

        if (array_key_exists('cliente_id', $data)) {
            $validator
                ->required('cliente_id', 'cliente')
                ->integer('cliente_id', 'cliente')
                ->exists('cliente_id', 'cliente', Cliente::class, 'id', 'El cliente indicado no existe.');
        }

        if (array_key_exists('tipo', $data)) {
            $validator->required('tipo', 'tipo de equipo')->string('tipo', 'tipo de equipo', 2, 50);
        }

        if (array_key_exists('marca', $data)) {
            $validator->required('marca', 'marca')->string('marca', 'marca', 1, 80);
        }

        if (array_key_exists('modelo', $data)) {
            $validator->required('modelo', 'modelo')->string('modelo', 'modelo', 1, 80);
        }

        if (array_key_exists('numero_serie', $data)) {
            $validator
                ->required('numero_serie', 'número de serie')
                ->string('numero_serie', 'número de serie', 2, 100)
                ->unique(
                    'numero_serie',
                    'número de serie',
                    Equipo::class,
                    'numero_serie',
                    $id,
                    'El número de serie ya está registrado.'
                );
        }

        $validator->validate();

        try {
            $equipo->fill($data)->save();
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                throw new ValidationException(['numero_serie' => ['El número de serie ya está registrado.']]);
            }

            throw $e;
        }

        return $this->find($equipo->id);
    }

    /**
     * Baja de equipo.
     *
     * Regla de negocio: si el equipo tiene órdenes, no se borra.
     * Se conserva el historial de reparaciones y además lo impide la FK
     * ON DELETE RESTRICT de ordenes_reparacion.equipo_id.
     */
    public function delete(int $id): void
    {
        $equipo = Equipo::query()->find($id);

        if ($equipo === null) {
            throw new NotFoundException('El equipo solicitado no existe.');
        }

        if ($equipo->ordenes()->exists()) {
            throw new ConflictException(
                'No se puede eliminar el equipo porque tiene órdenes de reparación asociadas.',
                ['equipo' => ['El historial de órdenes debe conservarse.']]
            );
        }

        $equipo->delete();
    }

    /** Código MySQL de número de serie duplicado. */
    private function isDuplicate(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
}
