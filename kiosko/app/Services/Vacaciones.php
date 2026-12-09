<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\Importacion;
use App\Models\SolicitudVacaciones;
use App\Support\Turnos;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reglas del calendario de vacaciones (las mismas que usa el kiosco para pintar el calendario).
 * Días que se descuentan: los días que trabaja el turno del empleado (config kiosko.turnos), menos festivos.
 * Los días bloqueados (inventario, etc.) no se pueden pedir.
 */
class Vacaciones
{
    /** @return array{festivos: array<string,string>, bloqueados: array<string,string>, primer_dia: string, ultimo_dia: string, hoy: string, laborables: list<int>, turno: array} */
    public function calendario(?Empleado $e = null): array
    {
        $hoy = CarbonImmutable::today();
        $turno = Turnos::de($e?->turno);

        return [
            'laborables' => $turno['dias'], // 1 = lunes … 7 = domingo
            'turno' => ['nombre' => $turno['nombre'], 'dias' => $turno['dias_texto']],
            'festivos' => config('kiosko.vacaciones.festivos', []),
            'bloqueados' => config('kiosko.vacaciones.bloqueados', []),
            'hoy' => $hoy->format('Y-m-d'),
            'primer_dia' => $hoy->addDays(max(1, (int) config('kiosko.vacaciones.anticipacion_dias', 1)))->format('Y-m-d'),
            'ultimo_dia' => $hoy->addMonthsNoOverflow((int) config('kiosko.vacaciones.meses_adelante', 4))->endOfMonth()->format('Y-m-d'),
        ];
    }

    /**
     * @param  list<int>|null  $laborables  días que trabaja (1 = lunes … 7 = domingo); null: los de quien no trae turno
     * @return array{dias: int, bloqueados: list<string>, regreso: CarbonImmutable}
     */
    public function contar(CarbonInterface $inicio, CarbonInterface $fin, ?array $laborables = null): array
    {
        $laborables = $laborables ?? Turnos::de(null)['dias'];
        $descansa = fn (CarbonImmutable $d) => ! in_array($d->dayOfWeekIso, $laborables, true);
        $festivos = config('kiosko.vacaciones.festivos', []);
        $bloq = config('kiosko.vacaciones.bloqueados', []);
        $dias = 0;
        $bloqueados = [];
        for ($d = CarbonImmutable::parse($inicio)->startOfDay(); $d->lte($fin); $d = $d->addDay()) {
            $k = $d->format('Y-m-d');
            if (isset($bloq[$k])) {
                $bloqueados[] = $k;
            } elseif (! $descansa($d) && ! isset($festivos[$k])) {
                $dias++;
            }
        }

        $regreso = CarbonImmutable::parse($fin)->startOfDay()->addDay();
        while ($descansa($regreso) || isset($festivos[$regreso->format('Y-m-d')]) || isset($bloq[$regreso->format('Y-m-d')])) {
            $regreso = $regreso->addDay();
        }

        return ['dias' => $dias, 'bloqueados' => $bloqueados, 'regreso' => $regreso];
    }

    /** Jefe directo según "Clave Supervisor". Si hay el mismo número en varias plantas, prefiere la suya. */
    public function jefeDe(Empleado $e): ?Empleado
    {
        if (! $e->clave_supervisor || $e->clave_supervisor === $e->numero_nomina) {
            return null;
        }

        return Empleado::where('numero_nomina', $e->clave_supervisor)
            ->whereNull('no_vino_en_carga_id')
            ->where('id', '!=', $e->id)
            ->get()
            ->sortBy(fn ($j) => $j->planta === $e->planta ? 0 : 1)
            ->first();
    }

    /** Días para mostrar, con coma decimal como en el recibo de nómina: 62.63 → "62,63", 10.0 → "10". */
    public static function dias(float|string|null $n): ?string
    {
        if ($n === null) {
            return null;
        }

        return str_replace('.', ',', rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.'));
    }

    /**
     * Saldo para el kiosco. Parte del saldo de nómina (archivo de saldos de vacaciones) y le resta
     * lo que nómina todavía no puede saber: las solicitudes en proceso y las que RH aprobó después
     * de publicar ese archivo. Sin saldo cargado devuelve null y el kiosco dice "Saldo no disponible".
     *
     * @return array{nomina: float, al: string, en_proceso: int, aprobadas_sin_reflejar: int, disponibles: float}|null
     */
    public function saldoDe(Empleado $e): ?array
    {
        $fila = DB::table('saldos_vacaciones')->where('planta', $e->planta)->where('numero_nomina', $e->numero_nomina)->first();
        if (! $fila) {
            return null;
        }
        $al = ($fila->importacion_id ? Importacion::find($fila->importacion_id)?->publicada_en : null) ?? Carbon::parse($fila->updated_at);

        $mias = SolicitudVacaciones::where('empleado_id', $e->id);
        $enProceso = (int) (clone $mias)->whereIn('estado', [SolicitudVacaciones::CON_JEFE, SolicitudVacaciones::CON_RH])->sum('dias');
        $aprobadas = (int) (clone $mias)->where('estado', SolicitudVacaciones::APROBADA)->where('rh_resuelto_en', '>', $al)->sum('dias');
        $nomina = round((float) $fila->saldo, 2);

        return [
            'nomina' => $nomina,
            'al' => $al->format('Y-m-d'),
            'en_proceso' => $enProceso,
            'aprobadas_sin_reflejar' => $aprobadas,
            'disponibles' => round($nomina - $enProceso - $aprobadas, 2),
        ];
    }
}
