<?php

namespace App\Models;

use App\Support\Panel;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Usuario del panel de administración (super admin o Admin RH). Los empleados entran al kiosco
 * con otro mecanismo (guard "kiosko" sobre Empleado) y no aparecen aquí.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'usuario', 'email', 'password', 'rol', 'secciones', 'activo'];

    protected $hidden = ['password', 'remember_token'];

    // mismos valores por omisión que la tabla, para que un usuario recién creado ya los tenga
    protected $attributes = ['rol' => Panel::ADMIN_RH, 'activo' => true];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'ultimo_acceso' => 'datetime',
            'password' => 'hashed',
            'secciones' => 'array',
            'activo' => 'boolean',
        ];
    }

    public function esSuperAdmin(): bool
    {
        return $this->rol === Panel::SUPER_ADMIN;
    }

    public function puedeVer(string $seccion): bool
    {
        if ($this->esSuperAdmin()) {
            return true;
        }
        if ($seccion === 'inicio') {
            return true;
        }

        return ! in_array($seccion, Panel::SOLO_SUPER, true) && in_array($seccion, $this->secciones ?? [], true);
    }

    /** Lo que el panel necesita saber de quien entró. */
    public function paraPanel(): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->name,
            'usuario' => $this->usuario,
            'rol' => $this->rol,
            'rol_nombre' => Panel::ROLES[$this->rol] ?? $this->rol,
            'secciones' => $this->esSuperAdmin() ? array_keys(Panel::SECCIONES) : Panel::limpiarSecciones($this->secciones),
        ];
    }
}
