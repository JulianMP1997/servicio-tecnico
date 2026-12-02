<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\EstadoOrden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Cliente extends Model
{
    protected $table = 'clientes';

    protected $fillable = [
        'nombre',
        'email',
        'telefono',
    ];

    public function equipos(): HasMany
    {
        return $this->hasMany(Equipo::class, 'cliente_id');
    }

    public function ordenes(): HasManyThrough
    {
        return $this->hasManyThrough(
            OrdenReparacion::class,
            Equipo::class,
            'cliente_id',
            'equipo_id'
        );
    }

    /**
     * Órdenes del cliente que todavía no fueron finalizadas.
     */
    public function ordenesAbiertas(): HasManyThrough
    {
        return $this->ordenes()
            ->whereIn('ordenes_reparacion.estado', EstadoOrden::ABIERTOS);
    }
}
