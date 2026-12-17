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
    /** @return array{festivos: array<string,string>, bloqueados: array<string,string>, primer_dia: string, ultimo_dia: string, hoy: string, laborables: list<int>, turno: array, seleccion: string} */
    public function calendario(?Empleado $e = null): array
    {
        $hoy = CarbonImmutable::today();
        $turno = Turnos::de($e?->turno);

        return [
            'seleccion' => config('kiosko.vacaciones.seleccion', 'dias'), // 'dias' (uno por uno) o 'periodo' (primero y último)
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
     * @return array{dias: int, fechas: list<string>, bloqueados: list<string>, regreso: CarbonImmutable}
     */
    public function contar(CarbonInterface $inicio, CarbonInterface $fin, ?array $laborables = null): array
    {
        $laborables = $laborables ?? Turnos::de(null)['dias'];
        $descansa = fn (CarbonImmutable $d) => ! in_array($d->dayOfWeekIso, $laborables, true);
        $festivos = config('kiosko.vacaciones.festivos', []);
        $bloq = config('kiosko.vacaciones.bloqueados', []);
        $dias = 0;
        $fechas = []; // los días que sí cuentan, en orden (para partir vacaciones y días sin goce)
        $bloqueados = [];
        for ($d = CarbonImmutable::parse($inicio)->startOfDay(); $d->lte($fin); $d = $d->addDay()) {
            $k = $d->format('Y-m-d');
            if (isset($bloq[$k])) {
                $bloqueados[] = $k;
            } elseif (! $descansa($d) && ! isset($festivos[$k])) {
                $dias++;
                $fechas[] = $k;
            }
        }

        $regreso = CarbonImmutable::parse($fin)->startOfDay()->addDay();
        while ($descansa($regreso) || isset($festivos[$regreso->format('Y-m-d')]) || isset($bloq[$regreso->format('Y-m-d')])) {
            $regreso = $regreso->addDay();
        }

        return ['dias' => $dias, 'fechas' => $fechas, 'bloqueados' => $bloqueados, 'regreso' => $regreso];
    }

    /**
     * Días elegidos uno por uno en el calendario. Todos deben ser días que trabaja (ni descanso, ni festivo,
     * ni bloqueado). El regreso es el siguiente día laboral después del último.
     *
     * @param  list<string>  $fechas  Y-m-d, en cualquier orden
     * @param  list<int>|null  $laborables
     * @return array{dias: int, fechas: list<string>, bloqueados: list<string>, no_laborables: list<string>, regreso: CarbonImmutable}
     */
    public function contarDias(array $fechas, ?array $laborables = null): array
    {
        $fechas = array_values(array_unique($fechas));
        sort($fechas);
        $buenas = [];
        $bloqueados = [];
        $noLaborables = [];
        foreach ($fechas as $k) {
            $d = CarbonImmutable::parse($k);
            $c = $this->contar($d, $d, $laborables);
            if ($c['bloqueados']) {
                $bloqueados[] = $k;
            } elseif ($c['dias'] === 0) {
                $noLaborables[] = $k;
            } else {
                $buenas[] = $k;
            }
        }
        $ultimo = $fechas ? CarbonImmutable::parse(end($fechas)) : CarbonImmutable::today();

        return [
            'dias' => count($buenas), 'fechas' => $buenas, 'bloqueados' => $bloqueados, 'no_laborables' => $noLaborables,
            'regreso' => $this->contar($ultimo, $ultimo, $laborables)['regreso'],
        ];
    }

    /**
     * El n-ésimo día hábil después de `desde`, según los días que trabaja (sin festivos ni bloqueados).
     * Pedido el lunes con 3 días → jueves.
     *
     * @param  list<int>|null  $laborables
     */
    public function diasHabilesDespues(CarbonInterface $desde, int $n, ?array $laborables = null): CarbonImmutable
    {
        $d = CarbonImmutable::parse($desde)->startOfDay();
        for ($cuenta = 0, $vueltas = 0; $cuenta < $n && $vueltas < 366; $vueltas++) {
            $d = $d->addDay();
            if ($this->contar($d, $d, $laborables)['dias'] === 1) {
                $cuenta++;
            }
        }

        return $d;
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
     * lo que nómina todavía no puede saber: las vacaciones en proceso y las que se aprobaron (el jefe, o RH
     * si no tenía jefe) después de publicar ese archivo. Los días sin goce de sueldo no usan saldo.
     * Sin saldo cargado devuelve null y el kiosco dice "Saldo no disponible".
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
        $conGoce = fn ($q) => (int) (clone $q)->sum('dias') - (int) (clone $q)->sum('dias_sin_goce');
        $enProceso = $conGoce((clone $mias)->whereIn('estado', [SolicitudVacaciones::CON_JEFE, SolicitudVacaciones::CON_RH]));
        $aprobadas = $conGoce((clone $mias)->where('estado', SolicitudVacaciones::APROBADA)
            ->where(fn ($q) => $q->where('rh_resuelto_en', '>', $al)->orWhere(fn ($q) => $q->whereNull('rh_resuelto_en')->where('jefe_resuelto_en', '>', $al))));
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
