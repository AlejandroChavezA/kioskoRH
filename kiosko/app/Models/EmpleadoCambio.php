<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un campo que cambió en una carga: de qué valor a cuál. */
class EmpleadoCambio extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function importacion(): BelongsTo
    {
        return $this->belongsTo(Importacion::class);
    }
}
