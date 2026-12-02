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

final class ClienteService
{
    /** @return array<int, array<string, mixed>> */
    public function all(?string $search = null): array
    {
        $query = Cliente::query()->withCount(['equipos', 'ordenesAbiertas']);

        if ($search !== null && $search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like): void {
                $q->where('nombre', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('telefono', 'like', $like);
            });
        }

        return $query
            ->orderBy('nombre')
            ->limit(300)
            ->get()
            ->map(static fn (Cliente $cliente): array => ClienteResource::make($cliente))
            ->all();
    }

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
            if ($this->isDuplicate($e)) {
                throw new ValidationException(['email' => ['El email ya está registrado.']]);
            }

            throw $e;
        }

        return $this->find($cliente->id);
    }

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

    private function isDuplicate(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
}
