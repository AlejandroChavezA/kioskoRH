<?php

namespace App\Models;

use App\Services\Vacaciones;
use App\Support\Turnos;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Licencia de maternidad: es un derecho, así que nadie la aprueba. RH la registra con las fechas de la incapacidad del IMSS. */
class LicenciaMaternidad extends Model
{
    protected $table = 'licencias_maternidad';

    public const EN_RH = 'en_rh';

    public const REGISTRADA = 'registrada';

    public const CANCELADA = 'cancelada';

    public const PARA_EMPLEADO = [self::EN_RH => 'En RH', self::REGISTRADA => 'Registrada', self::CANCELADA => 'Cancelada'];

    protected $fillable = ['empleado_id', 'fecha_parto', 'inicio', 'fin', 'estado'];

    protected function casts(): array
    {
        return ['fecha_parto' => 'date', 'inicio' => 'date', 'fin' => 'date', 'registrada_en' => 'datetime'];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function rh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rh_user_id');
    }

    /** La que tiene en trámite o vigente */
    public static function abiertaDe(Empleado $e): ?self
    {
        return self::where('empleado_id', $e->id)->where(fn ($q) => $q->where('estado', self::EN_RH)
            ->orWhere(fn ($q) => $q->where('estado', self::REGISTRADA)->whereDate('fin', '>=', today())))->latest('id')->first();
    }

    /** @return array{inicio: CarbonImmutable, fin: CarbonImmutable} */
    public static function estimar(CarbonImmutable $parto): array
    {
        $c = config('kiosko.maternidad');

        return ['inicio' => $parto->subDays($c['dias_antes']), 'fin' => $parto->addDays($c['dias_despues'] - 1)];
    }

    /** Recordatorio de la incapacidad: desde unos días antes del inicio estimado hasta que RH la registra */
    public static function documentosPorEntregar(Empleado $e): array
    {
        return self::where('empleado_id', $e->id)->where('estado', self::EN_RH)
            ->whereDate('inicio', '<=', today()->addDays(config('kiosko.maternidad.aviso_dias')))->get()
            ->map(fn (self $m) => ['folio' => $m->folio, 'dato_nombre' => 'Licencia de maternidad', 'documento' => 'incapacidad del IMSS', 'limite' => $m->inicio->format('Y-m-d'), 'vencida' => $m->inicio->lt(today()), 'permiso' => true])
            ->values()->all();
    }

    public function datos(): array
    {
        return [
            'id' => $this->id,
            'folio' => $this->folio,
            'fecha_parto' => $this->fecha_parto->format('Y-m-d'),
            'inicio' => $this->inicio->format('Y-m-d'),
            'fin' => $this->fin->format('Y-m-d'),
            'regreso' => app(Vacaciones::class)->diasHabilesDespues($this->fin, 1, Turnos::de($this->empleado->turno)['dias'])->format('Y-m-d'),
            'estado' => $this->estado,
            'estado_nombre' => self::PARA_EMPLEADO[$this->estado] ?? $this->estado,
            'enviada' => $this->created_at?->toIso8601String(),
        ];
    }
}
