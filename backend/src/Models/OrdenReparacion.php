<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ConflictException;
use App\Support\EstadoOrden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo Eloquent de la tabla `ordenes_reparacion`.
 *
 * Reglas de negocio representadas en el modelo:
 *   - Una orden finalizada es terminal (no se reabre).
 *   - El código legible (ORD-0001) se calcula, no se guarda.
 */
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

    // Convierte automáticamente las columnas de fecha a objetos Carbon.
    protected $casts = [
        'fecha_ingreso' => 'date:Y-m-d',
        'fecha_finalizacion' => 'datetime',
    ];

    // Agrega el atributo calculado `codigo` al serializar el modelo.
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

    /** Equipo al que pertenece la orden. */
    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class, 'equipo_id');
    }

    /** Scope reutilizable: OrdenReparacion::abiertas()->get(). */
    public function scopeAbiertas(Builder $query): Builder
    {
        return $query->whereIn('estado', EstadoOrden::ABIERTOS);
    }

    /** Scope reutilizable: OrdenReparacion::finalizadas()->get(). */
    public function scopeFinalizadas(Builder $query): Builder
    {
        return $query->where('estado', EstadoOrden::FINALIZADA);
    }

    /** Atajo de lectura para preguntar si la orden ya terminó. */
    public function estaFinalizada(): bool
    {
        return $this->estado === EstadoOrden::FINALIZADA;
    }

    /**
     * Código legible derivado del id: 1 -> ORD-0001.
     * No existe como columna; se genera al vuelo.
     */
    public function getCodigoAttribute(): string
    {
        return 'ORD-' . str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
