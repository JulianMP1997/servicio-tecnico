<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\EstadoOrden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Equipo extends Model
{
    protected $table = 'equipos';

    protected $fillable = [
        'cliente_id',
        'tipo',
        'marca',
        'modelo',
        'numero_serie',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function ordenes(): HasMany
    {
        return $this->hasMany(OrdenReparacion::class, 'equipo_id');
    }

    /**
     * Orden vigente del equipo (a lo sumo una por la restricción de la base).
     */
    public function ordenAbierta(): HasOne
    {
        return $this->hasOne(OrdenReparacion::class, 'equipo_id')
            ->whereIn('estado', EstadoOrden::ABIERTOS);
    }
}
