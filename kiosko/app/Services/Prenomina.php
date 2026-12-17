<?php

namespace App\Services;

use App\Models\Empleado;
use App\Support\PdfTexto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Prenómina semanal (cliente, dic. 2026). El sistema de nómina deja en una carpeta un PDF por semana con la
 * asistencia de todos ("Fecha de Asistencia Diaria Del "30/11/2026" Al "06/12/2026""), agrupada por
 * supervisor → turno → "Número  164729 : Apellido, Nombre" y siete renglones por persona (Lunes…Domingo) con
 * entrada, salida, incidencia y horas ordinarias, extra, extra a pago, dobles y triples.
 *
 * El kiosco no guarda nada: lee el PDF de la carpeta (lo leído se guarda en caché mientras el archivo no cambie)
 * y a cada quien le devuelve solo sus días. Los totales se suman aquí: el reporte no pone total a quien no
 * tuvo horas y su renglón se confundiría con el total del supervisor.
 */
class Prenomina
{
    public const DIAS = ['Lunes' => 1, 'Martes' => 2, 'Miércoles' => 3, 'Jueves' => 4, 'Viernes' => 5, 'Sábado' => 6, 'Domingo' => 7];

    /** Columnas del reporte por su posición horizontal en la hoja (en puntos): [desde, hasta) */
    private const COLUMNAS = [
        'fecha' => [150, 188], 'entrada' => [220, 255], 'salida' => [255, 285], 'incidencia' => [285, 335],
        'ordinarias' => [335, 372], 'extra' => [372, 410], 'extra_pago' => [410, 450], 'dobles' => [450, 480], 'triples' => [480, 600],
    ];

    public const HORAS = ['ordinarias', 'extra', 'extra_pago', 'dobles', 'triples'];

    /** Archivos que se revisan como máximo (los más nuevos), para no leer años de reportes viejos */
    private const MAX_ARCHIVOS = 20;

    /** Lo ya leído en esta petición, para no desempacarlo dos veces de la caché */
    private array $leidos = [];

    /**
     * Las semanas que hay en la carpeta, de la más reciente a la más vieja.
     *
     * @return list<array{inicio: string, fin: string, archivos: list<string>}>
     */
    public function semanas(): array
    {
        $carpeta = (string) config('kiosko.prenomina.carpeta');
        $archivos = is_dir($carpeta) ? array_values(array_filter(glob(rtrim($carpeta, '/').'/*') ?: [], fn ($f) => is_file($f) && preg_match('/\.pdf$/i', $f))) : [];
        usort($archivos, fn ($a, $b) => filemtime($b) <=> filemtime($a));

        $semanas = [];
        foreach (array_slice($archivos, 0, self::MAX_ARCHIVOS) as $archivo) {
            $periodo = $this->periodo($archivo);
            if (! $periodo) {
                continue;
            }
            $semanas[$periodo['inicio']] ??= [...$periodo, 'archivos' => []];
            $semanas[$periodo['inicio']]['archivos'][] = $archivo;
        }
        krsort($semanas);

        return array_slice(array_values($semanas), 0, max(1, (int) config('kiosko.prenomina.semanas', 4)));
    }

    /**
     * La prenómina de una persona: sus días de la semana pedida (o la más reciente) y sus totales.
     */
    public function de(Empleado $e, ?string $inicio = null): array
    {
        $semanas = $this->semanas();
        $semana = $inicio ? collect($semanas)->firstWhere('inicio', $inicio) : ($semanas[0] ?? null);
        $base = ['semanas' => array_map(fn ($s) => ['inicio' => $s['inicio'], 'fin' => $s['fin']], $semanas), 'semana' => null, 'encontrado' => false, 'dias' => [], 'totales' => null, 'incidencias' => (object) []];
        if (! $semana) {
            return $base;
        }

        $num = self::numero($e->numero_nomina);
        $dias = [];
        foreach ($semana['archivos'] as $archivo) {
            array_push($dias, ...($this->leer($archivo)['empleados'][$num] ?? []));
        }
        usort($dias, fn ($a, $b) => [$a['fecha'], $a['orden']] <=> [$b['fecha'], $b['orden']]);
        $dias = array_map(fn ($d) => array_diff_key($d, ['orden' => 1]), $dias);

        $totales = array_fill_keys(self::HORAS, 0.0);
        foreach ($dias as $d) {
            foreach (self::HORAS as $h) {
                $totales[$h] += $d[$h] ?? 0;
            }
        }
        $nombres = (array) config('kiosko.prenomina.incidencias', []);
        $codigos = array_unique(array_filter(array_column($dias, 'incidencia')));

        return [
            ...$base,
            'semana' => ['inicio' => $semana['inicio'], 'fin' => $semana['fin']],
            'encontrado' => $dias !== [],
            'dias' => $dias,
            'totales' => array_map(fn ($v) => round($v, 2), $totales),
            'incidencias' => (object) array_intersect_key($nombres, array_flip($codigos)),
        ];
    }

    /** El número como lo trae el reporte, sin ceros a la izquierda ("033443" y "33443" son la misma persona) */
    public static function numero(?string $n): string
    {
        return ltrim(trim((string) $n), '0');
    }

    /**
     * Lee un PDF (en caché mientras no cambie). Sin la línea "Fecha de Asistencia… Del … Al …" no se puede
     * saber de qué semana es y el archivo se ignora. Lo que no se pudo leer también se guarda (como false)
     * para no volver a intentarlo en cada consulta.
     *
     * @return array{inicio: string, fin: string, empleados: array<string, list<array>>}|null
     */
    public function leer(string $archivo): ?array
    {
        $llave = $this->llave('prenomina', $archivo);

        return ($this->leidos[$llave] ??= Cache::remember($llave, now()->addDays(60), function () use ($archivo) {
            try {
                return $this->analizar(PdfTexto::renglones($archivo)) ?? false;
            } catch (Throwable $ex) {
                Log::warning('No se pudo leer la prenómina', ['archivo' => basename($archivo), 'error' => $ex->getMessage()]);

                return false;
            }
        })) ?: null;
    }

    /** Solo la semana de un archivo: un dato chico en caché, para listar semanas sin desempacar cada PDF */
    private function periodo(string $archivo): ?array
    {
        return Cache::remember($this->llave('prenomina-periodo', $archivo), now()->addDays(60), function () use ($archivo) {
            $leido = $this->leer($archivo);

            return $leido ? ['inicio' => $leido['inicio'], 'fin' => $leido['fin']] : false;
        }) ?: null;
    }

    private function llave(string $tipo, string $archivo): string
    {
        clearstatcache(true, $archivo);

        return $tipo.':'.sha1($archivo.'|'.@filemtime($archivo).'|'.@filesize($archivo));
    }

    /**
     * Arma, por número de empleado, sus días. Solo guarda números, fechas, horas e incidencias; los nombres no.
     *
     * @param  list<list<array{x: float, texto: string}>>  $renglones
     */
    public function analizar(array $renglones): ?array
    {
        $inicio = $fin = null;
        $actual = null;
        $empleados = [];
        $orden = 0;
        foreach ($renglones as $r) {
            $t0 = $r[0]['texto'];
            if ($inicio === null && str_starts_with($t0, 'Fecha de Asistencia')) {
                $linea = implode(' ', array_column($r, 'texto'));
                if (preg_match_all('#(\d{1,2})/(\d{1,2})/(\d{4})#', $linea, $f, PREG_SET_ORDER) >= 2) {
                    $inicio = CarbonImmutable::create((int) $f[0][3], (int) $f[0][2], (int) $f[0][1]);
                    $fin = CarbonImmutable::create((int) $f[1][3], (int) $f[1][2], (int) $f[1][1]);
                }

                continue;
            }
            if ($t0 === 'Supervisor' || $t0 === 'Turno') {
                $actual = null;

                continue;
            }
            if ($t0 === 'Número') {
                $actual = self::numero($r[1]['texto'] ?? '');
                $actual = $actual === '' ? null : $actual;

                continue;
            }
            if ($actual === null || ! isset(self::DIAS[$t0]) || ! $inicio) {
                continue;
            }
            $dia = $this->dia($r, $t0, $inicio, $fin);
            if ($dia) {
                $empleados[$actual][] = $dia + ['orden' => $orden++];
            }
        }

        return $inicio ? ['inicio' => $inicio->format('Y-m-d'), 'fin' => $fin->format('Y-m-d'), 'empleados' => $empleados] : null;
    }

    private function dia(array $renglon, string $nombre, CarbonImmutable $inicio, CarbonImmutable $fin): ?array
    {
        $celdas = array_fill_keys(array_keys(self::COLUMNAS), null);
        $descanso = false;
        foreach (array_slice($renglon, 1) as $p) {
            if ($p['texto'] === 'Descanso') {
                $descanso = true;

                continue;
            }
            foreach (self::COLUMNAS as $col => [$desde, $hasta]) {
                if ($p['x'] >= $desde && $p['x'] < $hasta) {
                    $celdas[$col] = trim(($celdas[$col] ?? '').' '.$p['texto']);
                    break;
                }
            }
        }
        // el reporte trae solo el día del mes: la fecha es el día de la semana con ese número
        $fecha = null;
        for ($d = $inicio; $d->lte($fin); $d = $d->addDay()) {
            if ((int) $d->format('j') === (int) $celdas['fecha'] && $d->dayOfWeekIso === self::DIAS[$nombre]) {
                $fecha = $d;
                break;
            }
        }
        if (! $fecha) {
            return null;
        }
        $horas = fn ($v) => $v === null || ! is_numeric($v) ? null : (float) $v;

        return [
            'fecha' => $fecha->format('Y-m-d'),
            'descanso' => $descanso,
            'entrada' => $celdas['entrada'],
            'salida' => $celdas['salida'],
            'incidencia' => $celdas['incidencia'],
            ...array_combine(self::HORAS, array_map(fn ($h) => $horas($celdas[$h]), self::HORAS)),
        ];
    }
}
