<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lo que RH le contesta al empleado en un reporte; se lee en el kiosco. */
class ReporteRespuesta extends Model
{
    protected $table = 'reporte_respuestas';

    protected $fillable = ['reporte_id', 'user_id', 'texto'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function datos(): array
    {
        return ['de' => $this->user?->name ?? 'RH', 'texto' => $this->texto, 'cuando' => $this->created_at?->toIso8601String()];
    }
}
