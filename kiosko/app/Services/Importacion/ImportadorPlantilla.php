<?php

namespace App\Services\Importacion;

use App\Models\Importacion;
use App\Support\Turnos;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Carga incremental de la plantilla.
 *
 * 1. cargar(): el archivo entra a empleados_staging, se valida y se compara contra `empleados`.
 *    No toca la tabla final. Deja la carga "revisada" con el resumen (nuevos, cambios, sin cambios,
 *    faltantes) o "con_errores" si algo no pasó la validación.
 * 2. publicar(): en una sola transacción agrega los nuevos, actualiza solo los campos que cambiaron
 *    (guardando el historial) y marca a los que no vinieron. Nunca borra empleados.
 * 3. descartar(): tira la carga sin tocar nada.
 */
class ImportadorPlantilla
{
    private array $config;

    private Normalizador $normalizador;

    public function __construct(private LectorArchivo $lector)
    {
        $this->config = config('importacion');
        $this->normalizador = new Normalizador($this->config);
    }

    public function cargar(string $ruta, ?string $nombreOriginal = null, ?int $userId = null): Importacion
    {
        $imp = Importacion::create([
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

        try {
            $mapa = null;
            $claves = [];
            $turnosRaros = []; // turno no reconocido → cuántos empleados lo traen
            $sinTurno = 0;
            $lote = [];
            $total = 0;

            foreach ($this->lector->filas($ruta, $nombreOriginal) as $n => $celdas) {
                if ($mapa === null) {
                    // la primera fila con contenido es el encabezado
                    if (! array_filter($celdas, fn ($c) => ! Normalizador::vacia($c))) {
                        continue;
                    }
                    [$mapa, $desconocidos] = $this->normalizador->mapearEncabezados($celdas);
                    // un archivo de saldos también trae número, nombre e ingreso: publicarlo como plantilla
                    // dejaría sin NSS ni RFC a todos. Se rechaza.
                    if (array_filter($desconocidos, fn ($d) => str_starts_with(Normalizador::encabezado($d), 'saldo'))) {
                        $anotar('Este archivo es de saldos de vacaciones, no de la plantilla. Súbelo desde Importar datos y se reconocerá solo.');
                        break;
                    }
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

                if (! array_filter($celdas, fn ($c) => ! Normalizador::vacia($c))) {
                    continue; // renglón vacío
                }

                [$valores, $erroresFila] = $this->normalizador->fila($celdas, $mapa);
                $total++;

                foreach ($erroresFila as $e) {
                    $anotar("Fila {$n}: {$e}");
                }
                if ($valores['numero_nomina'] === null) {
                    $anotar("Fila {$n}: sin número de nómina");

                    continue;
                }
                if ($valores['nombre'] === null) {
                    $anotar("Fila {$n}: el empleado {$valores['numero_nomina']} no tiene nombre");
                }
                $clave = $valores['planta'].'|'.$valores['numero_nomina'];
                if (isset($claves[$clave])) {
                    $anotar("Fila {$n}: el número de nómina {$valores['numero_nomina']} está repetido (también en la fila {$claves[$clave]})");

                    continue;
                }
                $claves[$clave] = $n;

                // el turno decide qué días se descuentan en vacaciones; si no se reconoce, se avisa (no bloquea)
                $turno = trim((string) ($valores['turno'] ?? ''));
                if ($turno === '') {
                    $sinTurno++;
                } elseif (Turnos::clave($turno) === null) {
                    $turnosRaros[$turno] = ($turnosRaros[$turno] ?? 0) + 1;
                }

                $lote[] = $valores + [
                    'importacion_id' => $imp->id,
                    'fila' => $n,
                    'huella' => $this->normalizador->huella($valores),
                ];
                if (count($lote) >= 200) {
                    DB::table('empleados_staging')->insert($lote);
                    $lote = [];
                }
            }
            if ($lote) {
                DB::table('empleados_staging')->insert($lote);
            }

            $dias = config('kiosko.turno_sin_dato.dias_texto');
            if ($turnosRaros) {
                $lista = implode(', ', array_map(fn ($t, $c) => "\"{$t}\" ({$c})", array_slice(array_keys($turnosRaros), 0, 5), array_slice($turnosRaros, 0, 5)))
                    .(count($turnosRaros) > 5 ? ' y '.(count($turnosRaros) - 5).' más' : '');
                $anotar("Aviso: turno no reconocido: {$lista}. En vacaciones se les cuenta de {$dias}.");
            }
            if ($sinTurno) {
                $anotar('Aviso: '.($sinTurno === 1 ? '1 empleado no trae turno' : "{$sinTurno} empleados no traen turno").". En vacaciones se les cuenta de {$dias}.");
            }

            if ($mapa === null) {
                $anotar('El archivo está vacío.');
            } elseif ($total === 0 && ! $errores) {
                $anotar('El archivo no trae empleados.');
            }
        } catch (Throwable $e) {
            $anotar('No se pudo leer el archivo: '.$e->getMessage());
        }

        $bloqueantes = array_filter($errores, fn ($e) => ! str_starts_with($e, 'Aviso:'));
        if ($bloqueantes) {
            // no se publica nada si algo falla: se borra la temporal y queda el registro con los errores
            DB::table('empleados_staging')->where('importacion_id', $imp->id)->delete();
            $imp->update(['estado' => Importacion::CON_ERRORES, 'errores' => $errores, 'total' => $total ?? 0]);

            return $imp;
        }

        $resumen = $this->comparar($imp);
        $imp->update([
            'estado' => Importacion::REVISADA,
            'errores' => $errores ?: null,
            'total' => $total,
            ...$resumen,
            'requiere_confirmacion' => $this->superaUmbral($resumen['faltantes'], $imp),
        ]);

        return $imp;
    }

    public function publicar(Importacion $imp, bool $confirmado = false): Importacion
    {
        if ($imp->estado !== Importacion::REVISADA) {
            throw new RuntimeException("La carga #{$imp->id} no se puede publicar: está {$imp->estado}.");
        }

        return DB::transaction(function () use ($imp, $confirmado) {
            // se vuelve a comparar dentro de la transacción por si otra carga se publicó mientras tanto
            $diff = $this->diferencias($imp);
            $resumen = $this->contar($diff);

            if ($this->superaUmbral($resumen['faltantes'], $imp) && ! $confirmado) {
                throw new RuntimeException(
                    "Faltan {$resumen['faltantes']} empleados que sí están publicados. ¿Es el archivo correcto? Confirma para publicar."
                );
            }

            $ahora = now();
            $columnas = $this->config['columnas'];

            foreach (array_chunk($diff['nuevos'], 200) as $grupo) {
                DB::table('empleados')->insert(array_map(fn ($s) => array_intersect_key($s, array_flip($columnas)) + [
                    'huella' => $s['huella'],
                    'ultima_carga_id' => $imp->id,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ], $grupo));
            }

            $historial = [];
            foreach ($diff['cambios'] as [$actual, $nuevo]) {
                $campos = [];
                foreach ($columnas as $c) {
                    if ((string) $actual[$c] !== (string) $nuevo[$c]) {
                        $campos[$c] = $nuevo[$c];
                        $historial[] = [
                            'empleado_id' => $actual['id'],
                            'importacion_id' => $imp->id,
                            'campo' => $c,
                            'valor_anterior' => $actual[$c],
                            'valor_nuevo' => $nuevo[$c],
                            'created_at' => $ahora,
                        ];
                    }
                }
                DB::table('empleados')->where('id', $actual['id'])->update($campos + [
                    'huella' => $nuevo['huella'],
                    'ultima_carga_id' => $imp->id,
                    'no_vino_en_carga_id' => null,
                    'updated_at' => $ahora,
                ]);
            }
            foreach (array_chunk($historial, 200) as $grupo) {
                DB::table('empleado_cambios')->insert($grupo);
            }

            // los que no cambiaron pero estaban marcados como faltantes vuelven a estar presentes
            foreach (array_chunk($diff['regresan'], 500) as $ids) {
                DB::table('empleados')->whereIn('id', $ids)->update(['no_vino_en_carga_id' => null, 'updated_at' => $ahora]);
            }

            // los que no vinieron no se borran: se marcan para que RH decida
            foreach (array_chunk($diff['faltantes'], 500) as $ids) {
                DB::table('empleados')->whereIn('id', $ids)->whereNull('no_vino_en_carga_id')
                    ->update(['no_vino_en_carga_id' => $imp->id, 'updated_at' => $ahora]);
            }

            DB::table('empleados_staging')->where('importacion_id', $imp->id)->delete();
            $imp->update([...$resumen, 'estado' => Importacion::PUBLICADA, 'publicada_en' => $ahora]);

            return $imp;
        });
    }

    public function descartar(Importacion $imp): Importacion
    {
        if ($imp->estado === Importacion::PUBLICADA) {
            throw new RuntimeException("La carga #{$imp->id} ya está publicada.");
        }
        DB::table('empleados_staging')->where('importacion_id', $imp->id)->delete();
        $imp->update(['estado' => Importacion::DESCARTADA]);

        return $imp;
    }

    /**
     * Muestra de lo que va a pasar al publicar, para revisarla antes de confirmar.
     * El RFC y el NSS no se muestran: solo se indica que cambiaron.
     */
    public function vistaPrevia(Importacion $imp, int $limite = 8): array
    {
        if ($imp->estado !== Importacion::REVISADA) {
            return ['nuevos' => [], 'cambios' => [], 'faltantes' => []];
        }
        $diff = $this->diferencias($imp);
        $ocultos = ['rfc', 'nss'];
        $persona = fn (array $r) => ['numero' => $r['numero_nomina'], 'nombre' => $r['nombre'], 'puesto' => $r['puesto']];

        return [
            'nuevos' => array_map($persona, array_slice($diff['nuevos'], 0, $limite)),
            'cambios' => array_map(function ($par) use ($persona, $ocultos) {
                [$actual, $nuevo] = $par;
                $campos = [];
                foreach ($this->config['columnas'] as $c) {
                    if ((string) $actual[$c] !== (string) $nuevo[$c]) {
                        $oculto = in_array($c, $ocultos, true);
                        $campos[] = ['campo' => $c, 'antes' => $oculto ? null : $actual[$c], 'despues' => $oculto ? null : $nuevo[$c], 'oculto' => $oculto];
                    }
                }

                return $persona($nuevo) + ['campos' => $campos];
            }, array_slice($diff['cambios'], 0, $limite)),
            'faltantes' => DB::table('empleados')->whereIn('id', array_slice($diff['faltantes'], 0, $limite))
                ->get(['numero_nomina', 'nombre', 'puesto'])->map(fn ($r) => $persona((array) $r))->all(),
        ];
    }

    /** @return array{nuevos: int, cambios: int, sin_cambios: int, faltantes: int} */
    private function comparar(Importacion $imp): array
    {
        return $this->contar($this->diferencias($imp));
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

    /**
     * Compara la temporal contra `empleados` por planta + número de nómina, usando la huella
     * para no revisar campo por campo los renglones que no cambiaron.
     * Solo se buscan faltantes dentro de las plantas que trae el archivo.
     */
    private function diferencias(Importacion $imp): array
    {
        $staging = DB::table('empleados_staging')->where('importacion_id', $imp->id)->get()
            ->map(fn ($r) => (array) $r)->keyBy(fn ($r) => $r['planta'].'|'.$r['numero_nomina']);

        $plantas = $staging->pluck('planta')->unique()->values()->all();
        $actuales = DB::table('empleados')->whereIn('planta', $plantas)->get()
            ->map(fn ($r) => (array) $r)->keyBy(fn ($r) => $r['planta'].'|'.$r['numero_nomina']);

        $diff = ['nuevos' => [], 'cambios' => [], 'sin_cambios' => 0, 'faltantes' => [], 'regresan' => []];

        foreach ($staging as $clave => $nuevo) {
            $actual = $actuales[$clave] ?? null;
            if ($actual === null) {
                $diff['nuevos'][] = $nuevo;
            } elseif ($actual['huella'] !== $nuevo['huella']) {
                $diff['cambios'][] = [$actual, $nuevo];
            } else {
                $diff['sin_cambios']++;
                if ($actual['no_vino_en_carga_id'] !== null) {
                    $diff['regresan'][] = $actual['id'];
                }
            }
        }
        foreach ($actuales as $clave => $actual) {
            if (! isset($staging[$clave])) {
                $diff['faltantes'][] = $actual['id'];
            }
        }

        return $diff;
    }

    private function superaUmbral(int $faltantes, Importacion $imp): bool
    {
        if ($faltantes === 0) {
            return false;
        }
        $plantas = DB::table('empleados_staging')->where('importacion_id', $imp->id)->distinct()->pluck('planta');
        $publicados = DB::table('empleados')->whereIn('planta', $plantas)->count();

        return $publicados > 0 && ($faltantes / $publicados * 100) > $this->config['umbral_faltantes'];
    }
}
