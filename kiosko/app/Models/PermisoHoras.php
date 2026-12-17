<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Permiso por horas: llegar tarde o salir temprano. Lo pide el empleado y lo aprueba su jefe directo. */
class PermisoHoras extends Model
{
    protected $table = 'permisos_horas';

    public const CON_JEFE = 'con_jefe';

    public const APROBADO = 'aprobado';

    public const RECHAZADO = 'rechazado';

    /** siguen en pie: no se puede pedir otro igual para el mismo día */
    public const VIGENTES = [self::CON_JEFE, self::APROBADO];

    public const TIPOS = ['llegar_tarde' => 'Llegar tarde', 'salir_temprano' => 'Salir temprano'];

    /** un toque; el jefe lo ve al aprobar */
    public const MOTIVOS = ['Cita médica', 'Trámite personal', 'Asunto familiar', 'Otro motivo'];

    public const PARA_EMPLEADO = [
        self::CON_JEFE => 'Con tu jefe',
        self::APROBADO => 'Aprobado',
        self::RECHAZADO => 'No aprobado',
    ];

    protected $fillable = ['empleado_id', 'tipo', 'fecha', 'minutos', 'hora', 'momento', 'horario', 'motivo', 'estado', 'jefe_empleado_id'];

    protected function casts(): array
    {
        return ['fecha' => 'date', 'momento' => 'datetime', 'jefe_resuelto_en' => 'datetime', 'minutos' => 'integer'];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function jefe(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'jefe_empleado_id');
    }

    /** Lo que ven el empleado, su jefe y caseta (sin el nombre de la persona: cada quien lo agrega si le toca) */
    public function datos(): array
    {
        return [
            'id' => $this->id,
            'folio' => $this->folio,
            'tipo' => $this->tipo,
            'tipo_nombre' => self::TIPOS[$this->tipo] ?? $this->tipo,
            'fecha' => $this->fecha->format('Y-m-d'),
            'minutos' => $this->minutos,
            'hora' => $this->hora,
            'motivo' => $this->motivo,
            'estado' => $this->estado,
            'estado_nombre' => self::PARA_EMPLEADO[$this->estado] ?? $this->estado,
            'jefe' => $this->jefe?->nombre,
            'jefe_motivo' => $this->jefe_motivo,
            'enviado' => $this->created_at?->format('Y-m-d'),
        ];
    }
}
