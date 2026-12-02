<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ConflictException;
use App\Support\EstadoOrden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdenReparacion extends Model
{
    protected $table = 'ordenes_reparacion';

    protected $fillable = [
        'equipo_id',
        'fecha_ingreso',
        'descripcion_problema',
        'diagnostico',
        'estado',
        'fecha_finalizacion',
    ];

    protected $casts = [
        'fecha_ingreso' => 'date:Y-m-d',
        'fecha_finalizacion' => 'datetime',
    ];

    protected $appends = ['codigo'];

    /**
     * Protección adicional a la regla de negocio: una orden finalizada es
     * terminal y no puede volver a un estado abierto, ni siquiera desde
     * código que omita el servicio.
     */
    protected static function booted(): void
    {
        static::updating(function (self $orden): void {
            if (!$orden->isDirty('estado')) {
                return;
            }

            $anterior = (string) $orden->getOriginal('estado');
            $nuevo = (string) $orden->estado;

            if ($anterior === EstadoOrden::FINALIZADA && $nuevo !== EstadoOrden::FINALIZADA) {
                throw new ConflictException(
                    'Una orden finalizada no puede volver a un estado abierto.',
                    ['estado' => ['La orden ya está finalizada y no admite reapertura.']]
                );
            }
        });
    }

    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class, 'equipo_id');
    }

    public function scopeAbiertas(Builder $query): Builder
    {
        return $query->whereIn('estado', EstadoOrden::ABIERTOS);
    }

    public function scopeFinalizadas(Builder $query): Builder
    {
        return $query->where('estado', EstadoOrden::FINALIZADA);
    }

    public function estaFinalizada(): bool
    {
        return $this->estado === EstadoOrden::FINALIZADA;
    }

    public function getCodigoAttribute(): string
    {
        return 'ORD-' . str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
