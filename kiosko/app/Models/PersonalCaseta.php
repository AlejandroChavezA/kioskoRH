<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Quién tiene el perfil caseta en el kiosco. Lo asigna el super admin en el panel. */
class PersonalCaseta extends Model
{
    protected $table = 'personal_caseta';

    protected $fillable = ['empleado_id', 'asignado_por'];

    public static function es(Empleado $e): bool
    {
        return self::where('empleado_id', $e->id)->exists();
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function asignador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asignado_por');
    }
}
