<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Intentos fallidos, bloqueo y último acceso de cada empleado al kiosco.
 * pin_hash y pin_creado ya no se usan (por ahora se entra con el NSS); se quedan por si vuelve el PIN.
 */
class AccesoKiosco extends Model
{
    protected $table = 'accesos_kiosco';

    protected $guarded = ['id'];

    protected $hidden = ['pin_hash'];

    protected function casts(): array
    {
        return [
            'bloqueado_hasta' => 'datetime',
            'pin_creado' => 'datetime',
            'ultimo_acceso' => 'datetime',
        ];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function bloqueado(): bool
    {
        return $this->bloqueado_hasta !== null && $this->bloqueado_hasta->isFuture();
    }

    /** Suma un intento fallido; al llegar al límite bloquea unos minutos. Devuelve los intentos que quedan. */
    public function registrarFallo(): int
    {
        $max = config('kiosko.intentos');
        $this->intentos_fallidos++;
        if ($this->intentos_fallidos >= $max) {
            $this->intentos_fallidos = 0;
            $this->bloqueado_hasta = now()->addMinutes(config('kiosko.bloqueo_minutos'));
            $this->save();

            return 0;
        }
        $this->save();

        return $max - $this->intentos_fallidos;
    }

    public function registrarExito(): void
    {
        $this->forceFill(['intentos_fallidos' => 0, 'bloqueado_hasta' => null, 'ultimo_acceso' => now()])->save();
    }
}
