<?php

namespace App\Services\Importacion;

use App\Models\Importacion;
use App\Services\Vacaciones;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Carga del Excel de saldos de vacaciones (aparte de la plantilla).
 *
 * Mismo camino que la plantilla: cargar() valida y compara sin tocar nada, publicar() aplica todo
 * en una transacción, descartar() tira la carga. Cualquier error de validación no publica nada.
 *
 * Diferencia con la plantilla: el saldo es una foto de nómina, no un historial. Al publicar, los
 * saldos de las plantas que trae el archivo se reemplazan completos; quien no viene se queda sin
 * saldo y el kiosco muestra "Saldo no disponible" en lugar de un dato viejo.
 */
class ImportadorSaldos
{
    public const TIPO = 'saldos_vacaciones';

    private array $config;

    private Normalizador $normalizador;

    public function __construct(private LectorArchivo $lector)
    {
        $base = config('importacion');
        $this->config = $base['saldos'] + $base;
        // el normalizador conoce también las columnas que se reconocen pero no se guardan
        $this->normalizador = new Normalizador(['columnas' => [...$this->config['columnas'], ...$this->config['ignoradas']]] + $this->config);
    }

    /** ¿El encabezado del archivo es de saldos de vacaciones? (trae la columna de saldo) */
    public function reconoce(string $ruta, ?string $nombreOriginal = null): bool
    {
        try {
            foreach ($this->lector->filas($ruta, $nombreOriginal) as $celdas) {
                if (! array_filter($celdas, fn ($c) => ! Normalizador::vacia($c))) {
                    continue;
                }
                [$mapa] = $this->normalizador->mapearEncabezados($celdas);

                return in_array('saldo', $mapa, true);
            }
        } catch (Throwable) {
            // si no se puede leer, que lo reporte la importación normal
        }

        return false;
    }

    public function cargar(string $ruta, ?string $nombreOriginal = null, ?int $userId = null): Importacion
    {
        $imp = Importacion::create([
            'tipo' => self::TIPO,
            'archivo' => $nombreOriginal ?? basename($ruta),
            'estado' => Importacion::CARGANDO,
            'user_id' => $userId,
        ]);

        $errores = [];
        $anotar = function (string $msg) use (&$errores) {
            if (count($errores) < $this->config['max_errores']) {
                $errores[] = $msg;
            }
        };
        $total = 0;

        try {
            $mapa = null;
            $claves = [];
            $lote = [];

            foreach ($this->lector->filas($ruta, $nombreOriginal) as $n => $celdas) {
                if (! array_filter($celdas, fn ($c) => ! Normalizador::vacia($c))) {
                    continue; // renglón vacío
                }
                if ($mapa === null) {
                    [$mapa, $desconocidos] = $this->normalizador->mapearEncabezados($celdas);
                    $anchoEncabezado = max(array_keys(array_filter($celdas, fn ($c) => ! Normalizador::vacia($c)))) + 1;
                    $faltan = array_diff($this->config['obligatorias'], $mapa);
                    if ($faltan) {
                        $anotar('Faltan columnas obligatorias: '.implode(', ', $faltan).'. ¿Cambió el formato del archivo?');
                        break;
                    }
                    if ($desconocidos) {
                        $anotar('Aviso: columnas no reconocidas, se ignoran: '.implode(', ', $desconocidos));
                    }

                    continue;
                }

                [$v] = $this->normalizador->fila($celdas, $mapa);
                $total++;

                // el saldo trae coma decimal (62,63): en un CSV separado por comas y sin comillas se parte
                // en dos columnas y se guardaría 62. Mejor rechazar que publicar un saldo recortado.
                if (array_filter(array_slice($celdas, $anchoEncabezado), fn ($c) => ! Normalizador::vacia($c))) {
                    $anotar("Fila {$n}: trae más columnas que el encabezado. Si el saldo usa coma decimal (62,63), guarda el archivo como .xlsx o como CSV separado por punto y coma.");

                    continue;
                }

                if ($v['numero_nomina'] === null) {
                    $anotar("Fila {$n}: sin número de empleado");

                    continue;
                }
                $saldo = self::numero($v['saldo']);
                if ($saldo === null) {
                    $anotar("Fila {$n}: el empleado {$v['numero_nomina']} tiene un saldo no válido \"".($v['saldo'] ?? '').'"');

                    continue;
                }
                $clave = $v['planta'].'|'.$v['numero_nomina'];
                if (isset($claves[$clave])) {
                    $anotar("Fila {$n}: el número {$v['numero_nomina']} está repetido (también en la fila {$claves[$clave]})");

                    continue;
                }
                $claves[$clave] = $n;

                $v['saldo'] = number_format($saldo, 2, '.', '');
                $fila = array_intersect_key($v, array_flip($this->config['columnas']));
                $lote[] = $fila + ['importacion_id' => $imp->id, 'fila' => $n, 'huella' => $this->huella($fila)];
                if (count($lote) >= 200) {
                    DB::table('saldos_vacaciones_staging')->insert($lote);
                    $lote = [];
                }
            }
            if ($lote) {
                DB::table('saldos_vacaciones_staging')->insert($lote);
            }

            if ($mapa === null) {
                $anotar('El archivo está vacío.');
            } elseif ($total === 0 && ! $errores) {
                $anotar('El archivo no trae saldos.');
            }
        } catch (Throwable $e) {
            $anotar('No se pudo leer el archivo: '.$e->getMessage());
        }

        if (array_filter($errores, fn ($e) => ! str_starts_with($e, 'Aviso:'))) {
            DB::table('saldos_vacaciones_staging')->where('importacion_id', $imp->id)->delete();
            $imp->update(['estado' => Importacion::CON_ERRORES, 'errores' => $errores, 'total' => $total]);

            return $imp;
        }

        $diff = $this->diferencias($imp);
        foreach ($this->avisosContraPlantilla($diff) as $aviso) {
            $anotar($aviso);
        }
        $resumen = $this->contar($diff);
        $imp->update([
            'estado' => Importacion::REVISADA,
            'errores' => $errores ?: null,
            'total' => $total,
            ...$resumen,
            'requiere_confirmacion' => $this->superaUmbral($diff),
        ]);

        return $imp;
    }

    public function publicar(Importacion $imp, bool $confirmado = false): Importacion
    {
        if ($imp->estado !== Importacion::REVISADA) {
            throw new RuntimeException("La carga #{$imp->id} no se puede publicar: está {$imp->estado}.");
        }

        return DB::transaction(function () use ($imp, $confirmado) {
            $diff = $this->diferencias($imp);
            if ($this->superaUmbral($diff) && ! $confirmado) {
                throw new RuntimeException(
                    'Faltan '.count($diff['faltantes']).' empleados de la plantilla en el archivo de saldos. ¿Es el archivo correcto? Confirma para publicar.'
                );
            }

            // foto completa: se reemplazan los saldos de las plantas que trae el archivo
            $ahora = now();
            DB::table('saldos_vacaciones')->whereIn('planta', $diff['plantas'])->delete();
            $columnas = [...$this->config['columnas'], 'huella'];
            DB::table('saldos_vacaciones_staging')->where('importacion_id', $imp->id)->orderBy('id')
                ->chunk(200, function ($grupo) use ($columnas, $imp, $ahora) {
                    DB::table('saldos_vacaciones')->insert($grupo->map(fn ($r) => array_intersect_key((array) $r, array_flip($columnas)) + [
                        'importacion_id' => $imp->id, 'created_at' => $ahora, 'updated_at' => $ahora,
                    ])->all());
                });

            DB::table('saldos_vacaciones_staging')->where('importacion_id', $imp->id)->delete();
            $imp->update([...$this->contar($diff), 'estado' => Importacion::PUBLICADA, 'publicada_en' => $ahora]);

            return $imp;
        });
    }

    public function descartar(Importacion $imp): Importacion
    {
        if ($imp->estado === Importacion::PUBLICADA) {
            throw new RuntimeException("La carga #{$imp->id} ya está publicada.");
        }
        DB::table('saldos_vacaciones_staging')->where('importacion_id', $imp->id)->delete();
        $imp->update(['estado' => Importacion::DESCARTADA]);

        return $imp;
    }

    /** Muestra de lo que va a pasar al publicar. */
    public function vistaPrevia(Importacion $imp, int $limite = 8): array
    {
        if ($imp->estado !== Importacion::REVISADA) {
            return ['nuevos' => [], 'cambios' => [], 'faltantes' => []];
        }
        $diff = $this->diferencias($imp);
        $nombre = fn (array $r) => $diff['empleados'][$r['planta'].'|'.$r['numero_nomina']]['nombre'] ?? $r['nombre'];
        $saldo = fn ($s) => Vacaciones::dias($s); // con coma, como en el Excel de nómina

        return [
            'nuevos' => array_map(fn ($r) => ['numero' => $r['numero_nomina'], 'nombre' => $nombre($r), 'saldo' => $saldo($r['saldo'])], array_slice($diff['nuevos'], 0, $limite)),
            'cambios' => array_map(fn ($p) => ['numero' => $p[1]['numero_nomina'], 'nombre' => $nombre($p[1]), 'antes' => $saldo($p[0]['saldo']), 'despues' => $saldo($p[1]['saldo'])], array_slice($diff['cambios'], 0, $limite)),
            'faltantes' => array_map(fn ($e) => ['numero' => $e['numero_nomina'], 'nombre' => $e['nombre'], 'puesto' => $e['puesto']], array_slice($diff['faltantes'], 0, $limite)),
        ];
    }

    /** "12.5", "12,5", "-3", 7.25 → float; texto que no es número → null */
    public static function numero(?string $t): ?float
    {
        if ($t === null) {
            return null;
        }
        $t = str_replace(' ', '', $t);
        if (str_contains($t, ',') && ! str_contains($t, '.')) {
            $t = str_replace(',', '.', $t);
        }

        return is_numeric($t) ? round((float) $t, 2) : null;
    }

    // ------------------------------------------------------------------

    private function huella(array $fila): string
    {
        return hash('sha256', implode("\x1F", array_map(fn ($c) => $fila[$c] ?? "\0", $this->config['huella'])));
    }

    /**
     * Compara la temporal contra los saldos publicados y contra la plantilla.
     * nuevos: no tenían saldo · cambios: su saldo o departamento cambió · faltantes: están activos en
     * la plantilla pero no vienen en el archivo (se quedarán sin saldo) · sin_plantilla: vienen en el
     * archivo pero no están en la plantilla.
     */
    private function diferencias(Importacion $imp): array
    {
        $llave = fn ($r) => $r['planta'].'|'.$r['numero_nomina'];
        $staging = DB::table('saldos_vacaciones_staging')->where('importacion_id', $imp->id)->orderBy('fila')->get()
            ->map(fn ($r) => (array) $r)->keyBy($llave);
        $plantas = $staging->pluck('planta')->unique()->values()->all();
        $actuales = DB::table('saldos_vacaciones')->whereIn('planta', $plantas)->get()->map(fn ($r) => (array) $r)->keyBy($llave);
        $empleados = DB::table('empleados')->whereIn('planta', $plantas)->whereNull('no_vino_en_carga_id')
            ->get(['planta', 'numero_nomina', 'nombre', 'puesto'])->map(fn ($r) => (array) $r)->keyBy($llave);

        $diff = ['plantas' => $plantas, 'empleados' => $empleados->all(), 'nuevos' => [], 'cambios' => [], 'sin_cambios' => 0, 'faltantes' => [], 'sin_plantilla' => [], 'otro_nombre' => []];
        foreach ($staging as $clave => $nuevo) {
            $actual = $actuales[$clave] ?? null;
            if ($actual === null) {
                $diff['nuevos'][] = $nuevo;
            } elseif ($actual['huella'] !== $nuevo['huella']) {
                $diff['cambios'][] = [$actual, $nuevo];
            } else {
                $diff['sin_cambios']++;
            }

            $emp = $empleados[$clave] ?? null;
            if ($emp === null) {
                $diff['sin_plantilla'][] = $nuevo;
            } elseif ($nuevo['nombre'] !== null && self::nombreComparable($nuevo['nombre']) !== self::nombreComparable($emp['nombre'])) {
                $diff['otro_nombre'][] = [$nuevo, $emp];
            }
        }
        foreach ($empleados as $clave => $emp) {
            if (! isset($staging[$clave])) {
                $diff['faltantes'][] = $emp;
            }
        }

        return $diff;
    }

    private function contar(array $diff): array
    {
        return [
            'nuevos' => count($diff['nuevos']),
            'cambios' => count($diff['cambios']),
            'sin_cambios' => $diff['sin_cambios'],
            'faltantes' => count($diff['faltantes']),
        ];
    }

    /** @return list<string> */
    private function avisosContraPlantilla(array $diff): array
    {
        $ejemplos = fn (array $filas) => implode(', ', array_map(fn ($r) => $r['numero_nomina'], array_slice($filas, 0, 5))).(count($filas) > 5 ? '…' : '');
        $avisos = [];
        if ($n = count($diff['sin_plantilla'])) {
            $avisos[] = "Aviso: {$n} ".($n === 1 ? 'número no está' : 'números no están').' en la plantilla ('.$ejemplos($diff['sin_plantilla']).'). '.($n === 1 ? 'Su saldo se guarda y aparecerá cuando llegue' : 'Sus saldos se guardan y aparecerán cuando lleguen').' en la plantilla.';
        }
        if ($n = count($diff['otro_nombre'])) {
            $avisos[] = "Aviso: {$n} ".($n === 1 ? 'empleado tiene' : 'empleados tienen').' un nombre distinto al de la plantilla ('.$ejemplos(array_column($diff['otro_nombre'], 0)).'). Revisa que la planta y el número sean los correctos.';
        }

        return $avisos;
    }

    private function superaUmbral(array $diff): bool
    {
        $activos = count($diff['empleados']);
        $faltan = count($diff['faltantes']);

        return $activos > 0 && $faltan > 0 && ($faltan / $activos * 100) > $this->config['umbral_faltantes'];
    }

    private static function nombreComparable(string $nombre): string
    {
        return preg_replace('/\s+/', ' ', trim(Str::lower(Str::ascii($nombre))));
    }
}
