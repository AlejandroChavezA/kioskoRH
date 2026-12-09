<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Registro de accesos y acciones sensibles. Solo se agregan renglones. */
class Bitacora extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'bitacora';

    protected $guarded = ['id'];

    public static function registrar(string $tipo, string $accion, ?string $detalle = null, ?int $empleadoId = null, ?int $userId = null): self
    {
        return static::create([
            'tipo' => $tipo,
            'accion' => $accion,
            'detalle' => $detalle,
            'empleado_id' => $empleadoId,
            'user_id' => $userId,
            'ip' => request()?->ip(),
        ]);
    }
}
