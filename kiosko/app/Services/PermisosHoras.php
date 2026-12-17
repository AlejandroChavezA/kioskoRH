<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\PermisoHoras;
use App\Support\Turnos;
use Carbon\CarbonImmutable;

/**
 * Días y horas que se pueden elegir para llegar tarde o salir temprano, según el turno de la persona.
 * Las horas salen de su horario ("6:00 a 15:00"): cada media hora después de su entrada o antes de su salida,
 * hasta `horas_max`. Los turnos de noche cruzan la medianoche ("18:00 a 6:00", "24:00 a 6:00").
 * Sin horario conocido solo se elige cuánto tiempo (no hay hora).
 */
class PermisosHoras
{
    /** @return array{entrada: array{0:int,1:int}, salida: array{0:int,1:int}}|null */
    public static function horario(?string $turno): ?array
    {
        $texto = Turnos::de($turno)['horario'] ?? null;
        if (! $texto || ! preg_match('/(\d{1,2}):(\d{2})\s*a\s*(\d{1,2}):(\d{2})/', $texto, $m)) {
            return null;
        }

        return ['entrada' => [(int) $m[1], (int) $m[2]], 'salida' => [(int) $m[3], (int) $m[4]]];
    }

    /** Fecha y hora reales en que llega (tarde) o sale (temprano) ese día de trabajo */
    public static function momento(?array $horario, string $tipo, CarbonImmutable $fecha, int $minutos): ?CarbonImmutable
    {
        if (! $horario) {
            return null;
        }
        $a = fn (array $hm) => $fecha->startOfDay()->addHours($hm[0])->addMinutes($hm[1]);   // 24:00 = medianoche del día siguiente
        $entrada = $a($horario['entrada']);
        $salida = $a($horario['salida']);
        if ($salida->lte($entrada)) {
            $salida = $salida->addDay();
        }

        return $tipo === 'llegar_tarde' ? $entrada->addMinutes($minutos) : $salida->subMinutes($minutos);
    }

    /**
     * Por tipo: los días que puede elegir y, en cada uno, las horas que aún no pasan (desde hoy: al de primer
     * turno ya no le sale hoy para llegar tarde; al de la noche, sí). Solo sus días de trabajo y sin festivos.
     *
     * @return array<string, list<array{fecha: string, ocupado: ?string, horas: list<array{minutos: int, hora: ?string}>}>>
     */
    public function opciones(Empleado $e): array
    {
        $cfg = config('kiosko.permisos');
        $turno = Turnos::de($e->turno);
        $horario = self::horario($e->turno);
        $festivos = config('kiosko.vacaciones.festivos', []);
        $pasos = range($cfg['paso_minutos'], $cfg['horas_max'] * 60, $cfg['paso_minutos']);
        $ya = PermisoHoras::where('empleado_id', $e->id)->whereIn('estado', PermisoHoras::VIGENTES)
            ->where('fecha', '>=', now()->toDateString())->get(['tipo', 'fecha', 'folio'])
            ->mapWithKeys(fn ($p) => [$p->tipo.'|'.$p->fecha->format('Y-m-d') => $p->folio]);

        $res = [];
        foreach (array_keys(PermisoHoras::TIPOS) as $tipo) {
            $dias = [];
            $d = CarbonImmutable::today();
            for ($i = 0; $i <= $cfg['dias_adelante'] && count($dias) < $cfg['max_dias']; $i++, $d = $d->addDay()) {
                if (! in_array($d->dayOfWeekIso, $turno['dias'], true) || isset($festivos[$d->format('Y-m-d')])) {
                    continue;
                }
                $horas = [];
                foreach ($pasos as $min) {
                    $m = self::momento($horario, $tipo, $d, $min);
                    if ($m && $m->lte(now())) {
                        continue;   // ya pasó (hoy)
                    }
                    $horas[] = ['minutos' => $min, 'hora' => $m?->format('G:i')];
                }
                if ($horas) {
                    $dias[] = ['fecha' => $d->format('Y-m-d'), 'ocupado' => $ya[$tipo.'|'.$d->format('Y-m-d')] ?? null, 'horas' => $horas];
                }
            }
            $res[$tipo] = $dias;
        }

        return $res;
    }
}
