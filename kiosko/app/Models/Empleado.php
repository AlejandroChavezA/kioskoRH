<?php

namespace App\Models;

use Illuminate\Auth\Authenticatable as PuedeAutenticarse;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Copia de solo lectura de la plantilla. Solo la modifica una importación publicada
 * (App\Services\Importacion\ImportadorPlantilla); el kiosco nunca la edita directo.
 * Es el usuario del guard "kiosko": entra con su número de nómina y su NSS (ver Kiosko\SesionController).
 */
class Empleado extends Model implements Authenticatable
{
    use PuedeAutenticarse;

    // intentos y bloqueo viven en accesos_kiosco; la sesión nunca usa "recordarme"
    protected $guarded = ['id'];

    protected $hidden = ['huella'];

    protected function casts(): array
    {
        return [
            'fecha_ingreso' => 'date',
            'fecha_nacimiento' => 'date',
        ];
    }

    public function acceso(): HasOne
    {
        return $this->hasOne(AccesoKiosco::class);
    }

    public function cambios(): HasMany
    {
        return $this->hasMany(EmpleadoCambio::class);
    }

    /** NSS para mostrar en el kiosco: solo los últimos 4 dígitos. */
    public function nssEnmascarado(): ?string
    {
        return $this->nss ? str_repeat('•', max(0, strlen($this->nss) - 4)).substr($this->nss, -4) : null;
    }

    /** Lo usa el kiosco para entrar y para firmar. Sin NSS en la plantilla, nunca coincide. */
    public function nssCoincide(string $nss): bool
    {
        return $this->nss !== null && hash_equals($this->nss, $nss);
    }
}
