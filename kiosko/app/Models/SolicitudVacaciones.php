<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudVacaciones extends Model
{
    protected $table = 'solicitudes_vacaciones';

    public const CON_JEFE = 'con_jefe';

    public const RECHAZADA_JEFE = 'rechazada_jefe';

    public const CON_RH = 'con_rh';

    public const APROBADA = 'aprobada';

    public const RECHAZADA_RH = 'rechazada_rh';

    public const CANCELADA = 'cancelada';

    /** Las que apartan los días: no se puede pedir otra que se empalme. */
    public const ACTIVAS = [self::CON_JEFE, self::CON_RH, self::APROBADA];

    /** Como lo lee el empleado en el kiosco */
    public const PARA_EMPLEADO = [
        self::CON_JEFE => 'Con tu jefe',
        self::CON_RH => 'En RH',
        self::APROBADA => 'Aprobada',
        self::RECHAZADA_JEFE => 'Rechazada por tu jefe',
        self::RECHAZADA_RH => 'Rechazada por RH',
        self::CANCELADA => 'Cancelada',
    ];

    protected $fillable = ['empleado_id', 'fecha_inicio', 'fecha_fin', 'dias', 'regreso', 'estado', 'jefe_empleado_id'];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'regreso' => 'date',
            'jefe_resuelto_en' => 'datetime',
            'rh_resuelto_en' => 'datetime',
        ];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function jefe(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'jefe_empleado_id');
    }

    public function rh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rh_user_id');
    }

    /** Para el kiosco: lo que el empleado ve de su propia solicitud */
    public function paraEmpleado(): array
    {
        return [
            'folio' => $this->folio,
            'inicio' => $this->fecha_inicio->format('Y-m-d'),
            'fin' => $this->fecha_fin->format('Y-m-d'),
            'dias' => $this->dias,
            'estado' => $this->estado,
            'estado_nombre' => self::PARA_EMPLEADO[$this->estado] ?? $this->estado,
            'regreso' => $this->regreso?->format('Y-m-d'),
            'enviada' => $this->created_at?->format('Y-m-d'),
            // por dónde va: jefe directo (si tiene) y RH
            'jefe' => $this->jefe?->nombre,
            'jefe_resuelto' => $this->jefe_resuelto_en?->format('Y-m-d'),
            'rh_resuelto' => $this->rh_resuelto_en?->format('Y-m-d'),
            'motivo' => $this->estado === self::RECHAZADA_JEFE ? $this->jefe_motivo : ($this->estado === self::RECHAZADA_RH ? $this->rh_motivo : null),
        ];
    }
}
