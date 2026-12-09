<?php

namespace App\Models;

use App\Support\Evaluacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvaluacionDesempeno extends Model
{
    protected $table = 'evaluaciones_desempeno';

    public const BORRADOR = 'borrador';

    public const ENVIADA = 'enviada';       // el jefe la terminó; falta que el empleado la confirme

    public const CONFIRMADA = 'confirmada'; // el empleado la leyó en el kiosco; RH la imprime para firmar

    public const IMPRESA = 'impresa';

    /** Las que el empleado ya puede ver */
    public const VISIBLES = [self::ENVIADA, self::CONFIRMADA, self::IMPRESA];

    protected $fillable = ['anio', 'empleado_id', 'evaluador_id', 'estado', 'metas', 'conductas', 'desarrollo', 'comentario_final'];

    protected function casts(): array
    {
        return [
            'metas' => 'array',
            'conductas' => 'array',
            'promedio_metas' => 'float',
            'promedio_conductas' => 'float',
            'promedio_final' => 'float',
            'enviada_en' => 'datetime',
            'confirmada_en' => 'datetime',
            'impresa_en' => 'datetime',
        ];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function evaluador(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'evaluador_id');
    }

    public function impresor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impresa_por');
    }

    /** Respuestas y promedios, como los dibuja el kiosco */
    public function respuestas(): array
    {
        return [
            'folio' => $this->folio,
            'estado' => $this->estado,
            'metas' => $this->metas ?? [],
            'conductas' => (object) ($this->conductas ?? []),
            'desarrollo' => $this->desarrollo,
            'comentario_final' => $this->comentario_final,
            'promedio_metas' => $this->promedio_metas,
            'promedio_conductas' => $this->promedio_conductas,
            'promedio_final' => $this->promedio_final,
            'final_nivel' => $this->promedio_final ? Evaluacion::ESCALA_METAS[(int) round($this->promedio_final)][0] : null,
            'enviada' => $this->enviada_en?->format('Y-m-d'),
            'confirmada' => $this->confirmada_en?->format('Y-m-d'),
            'evaluador' => $this->evaluador?->nombre,
        ];
    }
}
