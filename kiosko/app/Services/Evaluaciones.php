<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\EvaluacionDesempeno;
use App\Support\Evaluacion;
use App\Support\Turnos;
use Illuminate\Support\Collection;

/**
 * Evaluación de desempeño anual. Evalúa el jefe directo (Clave Supervisor de la plantilla) a su gente
 * que no es administrativa (turnos de config('kiosko.evaluacion.excluir_turnos')).
 */
class Evaluaciones
{
    public static function anio(): int
    {
        return (int) (config('kiosko.evaluacion.anio') ?: now()->year);
    }

    /** ¿A esta persona le toca evaluación? Activa y que no sea administrativa. */
    public static function seEvalua(Empleado $e): bool
    {
        return $e->no_vino_en_carga_id === null
            && ! in_array(Turnos::clave($e->turno), array_map('strval', config('kiosko.evaluacion.excluir_turnos', [])), true);
    }

    /** Gente del jefe a la que le toca evaluación, por nombre */
    public function equipoDe(Empleado $jefe): Collection
    {
        return Empleado::query()->where('clave_supervisor', $jefe->numero_nomina)->whereNull('no_vino_en_carga_id')
            ->where('id', '!=', $jefe->id)->orderBy('nombre')->get()
            ->filter(fn (Empleado $e) => self::seEvalua($e))->values();
    }

    /** Jefe directo activo que la evalúa (por Clave Supervisor), o null si no está en la plantilla */
    public function jefeDe(Empleado $e): ?Empleado
    {
        if (! $e->clave_supervisor || $e->clave_supervisor === $e->numero_nomina) {
            return null;
        }

        return Empleado::where('numero_nomina', $e->clave_supervisor)->whereNull('no_vino_en_carga_id')->first();
    }

    public function esDeSuEquipo(Empleado $jefe, Empleado $e): bool
    {
        return $e->clave_supervisor !== null && $e->clave_supervisor === $jefe->numero_nomina && $e->id !== $jefe->id && self::seEvalua($e);
    }

    /**
     * Deja las respuestas con la forma del formato: hasta cinco metas (las que escribió el jefe, en su orden;
     * se ignoran las que quedaron en blanco) y solo las conductas A–F.
     */
    public function limpiar(array $datos): array
    {
        $max = (int) config('kiosko.evaluacion.metas_max', 5);
        $metas = [];
        $recibidas = $datos['metas'] ?? [];
        ksort($recibidas);   // la validación puede regresarlas en otro orden; el orden es el renglón del formato
        foreach ($recibidas as $m) {
            $nombre = trim((string) ($m['nombre'] ?? ''));
            $calif = isset($m['calif']) ? (int) $m['calif'] : null;
            $comentario = trim((string) ($m['comentario'] ?? '')) ?: null;
            if ($nombre === '' && $calif === null && $comentario === null) {
                continue;
            }
            if (count($metas) < $max) {
                $metas[] = ['nombre' => $nombre, 'calif' => $calif, 'comentario' => $comentario];
            }
        }
        $conductas = [];
        foreach (array_keys(Evaluacion::CONDUCTAS) as $k) {
            $c = $datos['conductas'][$k] ?? [];
            $conductas[$k] = ['calif' => isset($c['calif']) ? (int) $c['calif'] : null, 'comentario' => trim((string) ($c['comentario'] ?? '')) ?: null];
        }

        return [
            'metas' => $metas,
            'conductas' => $conductas,
            'desarrollo' => trim((string) ($datos['desarrollo'] ?? '')) ?: null,
            'comentario_final' => trim((string) ($datos['comentario_final'] ?? '')) ?: null,
        ];
    }

    /** Lo que falta para poder enviarla. Los comentarios son opcionales. */
    public function faltantes(EvaluacionDesempeno $ev): array
    {
        $falta = [];
        if (! $ev->metas) {
            $falta[] = 'Escribir al menos una meta de su puesto';
        }
        foreach ($ev->metas ?? [] as $m) {
            if ($m['calif'] === null) {
                $falta[] = 'Calificar la meta "'.($m['nombre'] ?: 'sin nombre').'"';
            } elseif ($m['nombre'] === '') {
                $falta[] = 'Ponerle nombre a la meta con calificación '.$m['calif'];
            }
        }
        foreach (Evaluacion::CONDUCTAS as $k => $c) {
            if (($ev->conductas[$k]['calif'] ?? null) === null) {
                $falta[] = "Calificar \"{$c[0]}\"";
            }
        }

        return $falta;
    }

    /** Promedio de cada sección y el final (promedio de las dos secciones), a dos decimales */
    public function calcularPromedios(EvaluacionDesempeno $ev): void
    {
        $prom = fn (array $v) => $v ? round(array_sum($v) / count($v), 2) : null;
        $metas = $prom(array_values(array_filter(array_column($ev->metas ?? [], 'calif'), fn ($c) => $c !== null)));
        $conductas = $prom(array_values(array_filter(array_column($ev->conductas ?? [], 'calif'), fn ($c) => $c !== null)));
        $ev->promedio_metas = $metas;
        $ev->promedio_conductas = $conductas;
        $ev->promedio_final = $metas !== null && $conductas !== null ? round(($metas + $conductas) / 2, 2) : ($metas ?? $conductas);
    }
}
