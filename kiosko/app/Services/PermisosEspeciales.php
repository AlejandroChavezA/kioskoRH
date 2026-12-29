<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\PermisoEspecial;
use App\Models\SolicitudVacaciones;
use App\Support\Turnos;
use Carbon\CarbonImmutable;

/** Días que se pueden elegir para un permiso por matrimonio o fallecimiento (config kiosko.permisos_especiales). */
class PermisosEspeciales
{
    public function __construct(private Vacaciones $vacaciones) {}

    /**
     * Por tipo, los días en que puede empezar. `fechas` son los días de trabajo que cubre desde ahí; `ocupado`, el folio
     * de otro permiso especial o de vacaciones que ya tiene en alguno de ellos.
     *
     * @return array<string, list<array{fecha: string, fechas: list<string>, ocupado: ?string}>>
     */
    public function opciones(Empleado $e): array
    {
        $ocupados = $this->ocupados($e);
        $res = [];
        foreach (array_keys(PermisoEspecial::TIPOS) as $tipo) {
            $cfg = config("kiosko.permisos_especiales.{$tipo}");
            $dias = [];
            for ($i = -$cfg['atras']; $i <= $cfg['adelante']; $i++) {
                $d = CarbonImmutable::today()->addDays($i);
                if (! $this->trabaja($e, $d)) {
                    continue;
                }
                $fechas = $this->desde($e, $d, max(1, $cfg['dias']));
                $folio = collect($fechas)->map(fn ($f) => $ocupados[$f] ?? null)->filter()->first();
                $dias[] = ['fecha' => $d->format('Y-m-d'), 'fechas' => $fechas, 'ocupado' => $folio];
            }
            $res[$tipo] = $dias;
        }

        return $res;
    }

    /** Hasta cuándo lleva el acta: días hábiles después del último día del permiso, o de hoy si ya pasó */
    public function limite(Empleado $e, string $tipo, string $ultimo): CarbonImmutable
    {
        $desde = CarbonImmutable::parse($ultimo)->max(CarbonImmutable::today());

        return $this->vacaciones->diasHabilesDespues($desde, config("kiosko.permisos_especiales.{$tipo}.dias_documento"), Turnos::de($e->turno)['dias']);
    }

    /** Un permiso especial que ya tiene en alguna de esas fechas */
    public static function enFechas(Empleado $e, array $fechas): ?PermisoEspecial
    {
        return PermisoEspecial::where('empleado_id', $e->id)->whereIn('estado', PermisoEspecial::VIGENTES)->get()
            ->first(fn (PermisoEspecial $p) => array_intersect($p->fechas, $fechas) !== []);
    }

    private function trabaja(Empleado $e, CarbonImmutable $d): bool
    {
        return in_array($d->dayOfWeekIso, Turnos::de($e->turno)['dias'], true)
            && ! isset(config('kiosko.vacaciones.festivos', [])[$d->format('Y-m-d')]);
    }

    /** @return list<string> */
    private function desde(Empleado $e, CarbonImmutable $d, int $n): array
    {
        $fechas = [];
        for ($i = 0; count($fechas) < $n && $i < 120; $i++, $d = $d->addDay()) {
            if ($this->trabaja($e, $d)) {
                $fechas[] = $d->format('Y-m-d');
            }
        }

        return $fechas;
    }

    /** @return array<string, string> fecha => folio */
    private function ocupados(Empleado $e): array
    {
        $res = [];
        foreach (SolicitudVacaciones::with('empleado')->where('empleado_id', $e->id)->whereIn('estado', SolicitudVacaciones::ACTIVAS)->get() as $s) {
            $res += array_fill_keys($s->diasPedidos(), $s->folio);
        }
        foreach (PermisoEspecial::where('empleado_id', $e->id)->whereIn('estado', PermisoEspecial::VIGENTES)->get() as $p) {
            $res += array_fill_keys($p->fechas, $p->folio);
        }

        return $res;
    }
}
