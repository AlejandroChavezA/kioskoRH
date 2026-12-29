<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cambio de un dato personal pedido en el kiosco. Solo domicilio, teléfono y número de hijos (cliente, dic. 2026).
 * Todo lo valida RH; hijos lleva acta de nacimiento y domicilio comprobante de domicilio.
 */
class SolicitudDato extends Model
{
    protected $table = 'solicitudes_datos';

    public const PENDIENTE = 'pendiente';

    public const VALIDADA = 'validada';

    public const RECHAZADA = 'rechazada';

    /** Lo que se puede cambiar y qué documento lleva a RH (null: ninguno, RH solo lo revisa) */
    public const DATOS = [
        'domicilio' => ['nombre' => 'Domicilio', 'documento' => 'comprobante de domicilio'],
        'telefono' => ['nombre' => 'Teléfono', 'documento' => null],
        'hijos' => ['nombre' => 'Número de hijos', 'documento' => 'acta de nacimiento'],
    ];

    /** Como lo lee el empleado en el kiosco */
    public const PARA_EMPLEADO = [
        self::PENDIENTE => 'En RH, por validar',
        self::VALIDADA => 'Validado por RH',
        self::RECHAZADA => 'No se actualizó',
    ];

    protected $fillable = ['empleado_id', 'dato', 'valor_anterior', 'valor_nuevo', 'documento', 'limite', 'estado'];

    protected function casts(): array
    {
        return ['limite' => 'date', 'rh_resuelto_en' => 'datetime'];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function rh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rh_user_id');
    }

    /** Ya se pasó el plazo para llevar el documento y RH todavía no lo valida */
    public function vencida(): bool
    {
        return $this->estado === self::PENDIENTE && $this->documento && $this->limite && $this->limite->lt(today());
    }

    /** Para el kiosco: lo que el empleado ve de su propia solicitud */
    public function paraEmpleado(): array
    {
        return [
            'id' => $this->id,
            'folio' => $this->folio,
            'dato' => $this->dato,
            'dato_nombre' => self::DATOS[$this->dato]['nombre'] ?? $this->dato,
            'valor_nuevo' => $this->valor_nuevo,
            'documento' => $this->documento,
            'limite' => $this->limite?->format('Y-m-d'),
            'vencida' => $this->vencida(),
            'estado' => $this->estado,
            'estado_nombre' => self::PARA_EMPLEADO[$this->estado] ?? $this->estado,
            'motivo' => $this->estado === self::RECHAZADA ? $this->rh_motivo : null,
            'pedida' => $this->created_at?->format('Y-m-d'),
            'creado' => $this->created_at?->toIso8601String(),   // para ordenar "Mis reportes"
        ];
    }
}
