<?php

namespace App\Models;

use App\Services\Vacaciones;
use App\Support\Turnos;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudVacaciones extends Model
{
    protected $table = 'solicitudes_vacaciones';

    public const CON_JEFE = 'con_jefe';

    public const RECHAZADA_JEFE = 'rechazada_jefe';

    /** Solo quien no tiene jefe en la plantilla: la aprueba RH. Con jefe, la aprobación del jefe es la final. */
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

    /**
     * Tipo, según cuántos días van sin goce de sueldo (dias_sin_goce). Si no le alcanzan los días, primero se usan
     * los de vacaciones y el resto va sin goce: pide 3 y tiene 2 → mixta. Todo lo aprueba el jefe directo.
     */
    public const VACACIONES = 'vacaciones';

    public const SIN_GOCE = 'sin_goce';

    public const MIXTA = 'mixta';

    public const TIPOS = [self::VACACIONES => 'Vacaciones', self::SIN_GOCE => 'Permiso sin goce de sueldo', self::MIXTA => 'Vacaciones y días sin goce de sueldo'];

    protected $fillable = ['empleado_id', 'fecha_inicio', 'fecha_fin', 'fechas', 'dias', 'dias_sin_goce', 'vacaciones_hasta', 'sin_goce_desde', 'regreso', 'estado', 'jefe_empleado_id'];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'fechas' => 'array',
            'regreso' => 'date',
            'vacaciones_hasta' => 'date',
            'sin_goce_desde' => 'date',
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

    protected function tipo(): Attribute
    {
        return Attribute::get(fn () => $this->dias_sin_goce <= 0 ? self::VACACIONES : ($this->dias_sin_goce >= $this->dias ? self::SIN_GOCE : self::MIXTA));
    }

    /**
     * Los días que pidió, en orden (Y-m-d). Desde diciembre 2026 se eligen uno por uno y se guardan en `fechas`;
     * las solicitudes de antes no las traen y sus días son los laborables de su turno entre el primero y el último.
     *
     * @return list<string>
     */
    public function diasPedidos(): array
    {
        if (is_array($this->fechas) && $this->fechas) {
            return array_values($this->fechas);
        }

        return $this->laborablesDelPeriodo();
    }

    /**
     * Si los días van seguidos (todos los que trabaja entre el primero y el último): se muestra "4–8 feb".
     * Si no, se muestran uno por uno: "1, 4 y 9 feb".
     */
    public function seguidos(): bool
    {
        return $this->diasPedidos() === $this->laborablesDelPeriodo();
    }

    /** @return list<string> */
    private function laborablesDelPeriodo(): array
    {
        return $this->laborables ??= app(Vacaciones::class)
            ->contar($this->fecha_inicio, $this->fecha_fin, Turnos::de($this->empleado?->turno)['dias'])['fechas'];
    }

    /** @var list<string>|null */
    private ?array $laborables = null;

    /** Cómo se reparten los días: vacaciones pagadas primero y luego los días sin goce de sueldo */
    public function partes(): array
    {
        return [
            'fechas' => $this->diasPedidos(),
            'seguidos' => $this->seguidos(),
            'tipo' => $this->tipo,
            'tipo_nombre' => self::TIPOS[$this->tipo],
            'dias_vacaciones' => $this->dias - (int) $this->dias_sin_goce,
            'dias_sin_goce' => (int) $this->dias_sin_goce,
            'vacaciones_hasta' => $this->vacaciones_hasta?->format('Y-m-d'),
            'sin_goce_desde' => $this->sin_goce_desde?->format('Y-m-d'),
        ];
    }

    /** Para el kiosco: lo que el empleado ve de su propia solicitud */
    public function paraEmpleado(): array
    {
        return [
            'id' => $this->id,
            'folio' => $this->folio,
            ...$this->partes(),
            'inicio' => $this->fecha_inicio->format('Y-m-d'),
            'fin' => $this->fecha_fin->format('Y-m-d'),
            'dias' => $this->dias,
            'estado' => $this->estado,
            'estado_nombre' => self::PARA_EMPLEADO[$this->estado] ?? $this->estado,
            'regreso' => $this->regreso?->format('Y-m-d'),
            'enviada' => $this->created_at?->format('Y-m-d'),
            // por dónde va: jefe directo; RH solo si no tenía jefe en la plantilla
            'jefe' => $this->jefe?->nombre,
            'jefe_resuelto' => $this->jefe_resuelto_en?->format('Y-m-d'),
            'rh_resuelto' => $this->rh_resuelto_en?->format('Y-m-d'),
            'motivo' => $this->estado === self::RECHAZADA_JEFE ? $this->jefe_motivo : ($this->estado === self::RECHAZADA_RH ? $this->rh_motivo : null),
        ];
    }
}
