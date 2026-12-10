<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\EstadoOrden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Modelo Eloquent de la tabla `clientes`.
 *
 * $fillable es la lista blanca de campos que se pueden asignar masivamente
 * con create()/fill(). Si agregás una columna nueva y querés guardarla
 * desde el servicio, tenés que sumarla acá.
 */
class Cliente extends Model
{
    protected $table = 'clientes';

    protected $fillable = [
        'nombre',
        'email',
        'telefono',
    ];

    /** Un cliente tiene muchos equipos (equipos.cliente_id). */
    public function equipos(): HasMany
    {
        return $this->hasMany(Equipo::class, 'cliente_id');
    }

    /**
     * Órdenes del cliente a través de sus equipos.
     * Cliente -> Equipos -> Órdenes.
     */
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
