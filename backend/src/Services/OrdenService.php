<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Equipo;
use App\Models\OrdenReparacion;
use App\Resources\OrdenResource;
use App\Support\EstadoOrden;
use App\Support\Sanitizer;
use App\Support\Validator;
use Illuminate\Database\Capsule\Manager as DB;
use Illuminate\Database\QueryException;

final class OrdenService
{
    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function all(array $filters = []): array
    {
        $search = Sanitizer::text($filters['search'] ?? null);
        $estado = Sanitizer::text($filters['estado'] ?? null);
        $clienteId = Sanitizer::integer($filters['cliente_id'] ?? null);
        $clienteTexto = Sanitizer::text($filters['cliente'] ?? null);
        $soloAbiertas = (string) ($filters['abiertas'] ?? '') === '1';

        if ($estado !== null && $estado !== '' && !EstadoOrden::isValid($estado)) {
            throw new ValidationException([
                'estado' => ['El estado indicado no es válido. Valores permitidos: ' . implode(', ', EstadoOrden::TODOS) . '.'],
            ]);
        }

        $query = OrdenReparacion::query()->with('equipo.cliente');

        if ($estado !== null && $estado !== '') {
            $query->where('estado', $estado);
        }

        if ($soloAbiertas) {
            $query->abiertas();
        }

        if ($clienteId !== null) {
            $query->whereHas('equipo', function ($equipo) use ($clienteId): void {
                $equipo->where('cliente_id', $clienteId);
            });
        }

        if ($clienteTexto !== null && $clienteTexto !== '') {
            $query->whereHas('equipo', function ($equipo) use ($clienteTexto): void {
                $equipo->whereHas('cliente', function ($cliente) use ($clienteTexto): void {
                    $cliente->where('nombre', 'like', '%' . $clienteTexto . '%');
                });
            });
        }

        if ($search !== null && $search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like): void {
                $q->where('descripcion_problema', 'like', $like)
                    ->orWhere('diagnostico', 'like', $like)
                    ->orWhereHas('equipo', function ($equipo) use ($like): void {
                        $equipo->where('numero_serie', 'like', $like)
                            ->orWhere('marca', 'like', $like)
                            ->orWhere('modelo', 'like', $like)
                            ->orWhereHas('cliente', function ($cliente) use ($like): void {
                                $cliente->where('nombre', 'like', $like);
                            });
                    });
            });
        }

        return $query
            ->orderByDesc('fecha_ingreso')
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->map(static fn (OrdenReparacion $orden): array => OrdenResource::make($orden))
            ->all();
    }

    public function find(int $id): array
    {
        $orden = OrdenReparacion::query()
            ->with('equipo.cliente')
            ->find($id);

        if ($orden === null) {
            throw new NotFoundException('La orden de reparación solicitada no existe.');
        }

        return OrdenResource::make($orden);
    }

    public function create(array $input): array
    {
        $data = Sanitizer::map($input, [
            'equipo_id' => 'integer',
            'fecha_ingreso' => 'date',
            'descripcion_problema' => 'multiline',
            'diagnostico' => 'multiline',
            'estado' => 'text',
        ]);

        $estado = $data['estado'] ?? null;

        if ($estado === null || $estado === '') {
            $estado = EstadoOrden::PENDIENTE;
        }

        $data['estado'] = $estado;

        $validator = new Validator($data);
        $validator
            ->required('equipo_id', 'equipo')
            ->integer('equipo_id', 'equipo')
            ->exists('equipo_id', 'equipo', Equipo::class, 'id', 'El equipo indicado no existe.')
            ->required('fecha_ingreso', 'fecha de ingreso')
            ->date('fecha_ingreso', 'fecha de ingreso', true)
            ->required('descripcion_problema', 'descripción del problema')
            ->string('descripcion_problema', 'descripción del problema', 10, 2000)
            ->string('diagnostico', 'diagnóstico', 0, 2000)
            ->required('estado', 'estado')
            ->in('estado', 'estado', EstadoOrden::TODOS);
        $validator->validate();

        if ($data['estado'] === EstadoOrden::FINALIZADA) {
            throw new ValidationException([
                'estado' => ['Una orden nueva no puede crearse directamente como finalizada.'],
            ]);
        }

        if (($data['diagnostico'] ?? null) === '') {
            $data['diagnostico'] = null;
        }

        try {
            $orden = DB::transaction(function () use ($data): OrdenReparacion {
                // Bloquea el equipo para serializar creaciones concurrentes.
                $equipo = Equipo::query()->whereKey($data['equipo_id'])->lockForUpdate()->first();

                if ($equipo === null) {
                    throw new ValidationException(['equipo_id' => ['El equipo indicado no existe.']]);
                }

                $tieneOrdenAbierta = OrdenReparacion::query()
                    ->where('equipo_id', $equipo->id)
                    ->whereIn('estado', EstadoOrden::ABIERTOS)
                    ->lockForUpdate()
                    ->exists();

                if ($tieneOrdenAbierta) {
                    throw new ConflictException(
                        'El equipo ya tiene una orden de reparación abierta.',
                        ['equipo_id' => ['Debe finalizar la orden vigente antes de crear una nueva.']]
                    );
                }

                return OrdenReparacion::create([
                    'equipo_id' => $equipo->id,
                    'fecha_ingreso' => $data['fecha_ingreso'],
                    'descripcion_problema' => $data['descripcion_problema'],
                    'diagnostico' => $data['diagnostico'] ?? null,
                    'estado' => $data['estado'],
                    'fecha_finalizacion' => null,
                ]);
            });
        } catch (QueryException $e) {
            // Salvaguarda final ante una carrera entre dos peticiones.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new ConflictException(
                    'El equipo ya tiene una orden de reparación abierta.',
                    ['equipo_id' => ['Debe finalizar la orden vigente antes de crear una nueva.']]
                );
            }

            throw $e;
        }

        return $this->find($orden->id);
    }

    public function update(int $id, array $input): array
    {
        $data = Sanitizer::map($input, [
            'diagnostico' => 'multiline',
            'estado' => 'text',
        ]);

        if ($data === []) {
            throw new ValidationException(['body' => ['No se enviaron campos para actualizar.']]);
        }

        $validator = new Validator($data);

        if (array_key_exists('diagnostico', $data)) {
            $validator->string('diagnostico', 'diagnóstico', 0, 2000);
        }

        if (array_key_exists('estado', $data)) {
            $validator->required('estado', 'estado')->in('estado', 'estado', EstadoOrden::TODOS);
        }

        $validator->validate();

        DB::transaction(function () use ($id, $data): void {
            $orden = OrdenReparacion::query()->lockForUpdate()->find($id);

            if ($orden === null) {
                throw new NotFoundException('La orden de reparación solicitada no existe.');
            }

            $estadoAnterior = $orden->estado;

            if (array_key_exists('estado', $data)) {
                $estadoNuevo = $data['estado'];

                if ($estadoAnterior === EstadoOrden::FINALIZADA && $estadoNuevo !== EstadoOrden::FINALIZADA) {
                    throw new ConflictException(
                        'Una orden finalizada no puede volver a un estado abierto.',
                        ['estado' => ['La orden ya está finalizada y no admite reapertura.']]
                    );
                }

                if ($estadoNuevo === EstadoOrden::FINALIZADA && $estadoAnterior !== EstadoOrden::FINALIZADA) {
                    $data['fecha_finalizacion'] = date('Y-m-d H:i:s');
                }

                if ($estadoNuevo !== EstadoOrden::FINALIZADA) {
                    $data['fecha_finalizacion'] = null;
                }
            }

            if (array_key_exists('diagnostico', $data) && $data['diagnostico'] === '') {
                $data['diagnostico'] = null;
            }

            $orden->fill($data)->save();
        });

        return $this->find($id);
    }
}
