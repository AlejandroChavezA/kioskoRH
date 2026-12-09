<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un voto del mes. Quien tiene gente a cargo es supervisor: solo se vota por él como supervisor
 * destacado; los demás, solo como compañero destacado (ver App\Services\Votaciones).
 */
class Voto extends Model
{
    public const CATEGORIAS = [
        'companero' => 'Compañero destacado',
        'supervisor' => 'Supervisor destacado',
    ];

    protected $fillable = ['periodo', 'categoria', 'empleado_id', 'nominado_id'];

    public function nominado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'nominado_id');
    }

    public function votante(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }
}
