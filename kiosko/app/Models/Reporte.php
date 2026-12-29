<?php

namespace App\Models;

use App\Support\Reportes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Reporte de "Te escuchamos" que RH contesta por escrito. */
class Reporte extends Model
{
    protected $table = 'reportes';

    public const NUEVO = 'nuevo';

    public const PROCESO = 'proceso';

    public const CERRADO = 'cerrado';

    public const PARA_EMPLEADO = [self::NUEVO => 'En revisión', self::PROCESO => 'En revisión', self::CERRADO => 'Resuelto'];

    protected $fillable = ['empleado_id', 'tema', 'motivo', 'cuando', 'ruta', 'comentario', 'estado'];

    protected function casts(): array
    {
        return ['sin_leer' => 'boolean', 'cerrado_en' => 'datetime'];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function respuestas(): HasMany
    {
        return $this->hasMany(ReporteRespuesta::class)->orderBy('id');
    }

    /** Los abiertos, los resueltos en los últimos $dias y los que tienen respuesta sin leer */
    public function scopeVigentes(Builder $q, int $dias): void
    {
        $q->where(fn ($q) => $q->where('estado', '!=', self::CERRADO)->orWhere('cerrado_en', '>=', now()->subDays($dias))->orWhere('sin_leer', true));
    }

    /** Lo común para el kiosco y el panel */
    public function datos(): array
    {
        return [
            'id' => $this->id,
            'folio' => $this->folio,
            'tema' => $this->tema,
            'tema_nombre' => Reportes::TEMAS[$this->tema][0] ?? $this->tema,
            'motivo' => $this->motivo,
            'cuando' => $this->cuando,
            'ruta' => $this->ruta,
            'comentario' => $this->comentario,
            'estado' => $this->estado,
            'estado_nombre' => self::PARA_EMPLEADO[$this->estado] ?? $this->estado,
            'sin_leer' => (bool) $this->sin_leer,
            'creado' => $this->created_at?->toIso8601String(),
            'respuestas' => $this->respuestas->map->datos()->values(),
        ];
    }
}
