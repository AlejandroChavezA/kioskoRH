<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una carga de archivo (Excel/CSV de la plantilla).
 * Estados: cargando → revisada → publicada | descartada, o con_errores si no pasó la validación.
 */
class Importacion extends Model
{
    protected $table = 'importaciones';

    public const CARGANDO = 'cargando';

    public const REVISADA = 'revisada';

    public const CON_ERRORES = 'con_errores';

    public const PUBLICADA = 'publicada';

    public const DESCARTADA = 'descartada';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'errores' => 'array',
            'requiere_confirmacion' => 'boolean',
            'publicada_en' => 'datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
