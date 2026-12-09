<?php

namespace App\Services;

use App\Models\Empleado;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Votación del mes. Se vota por cualquier persona activa de la plantilla, de cualquier planta, menos uno mismo.
 * Quien tiene gente a cargo (según la Clave Supervisor de la plantilla) es supervisor y solo
 * aparece en "Supervisor destacado"; los demás, solo en "Compañero destacado".
 */
class Votaciones
{
    public const MAX_RESULTADOS = 8;

    public function __construct(private Equipos $equipos) {}

    public static function periodo(?Carbon $fecha = null): string
    {
        return ($fecha ?? now())->format('Y-m');
    }

    public static function nombreMes(string $periodo): string
    {
        return Carbon::createFromFormat('Y-m-d', $periodo.'-01')->locale('es')->translatedFormat('F \d\e Y');
    }

    /** ¿Esta persona puede recibir votos en esta categoría? */
    public function puedeRecibir(Empleado $nominado, string $categoria): bool
    {
        $esSupervisor = $this->equipos->aCargoDe($nominado) > 0;

        return $categoria === 'supervisor' ? $esSupervisor : ! $esSupervisor;
    }

    /**
     * Busca solo por nombre (sin importar acentos ni mayúsculas; todas las palabras deben aparecer).
     * Devuelve únicamente el id y el nombre: ni número, ni puesto, ni área.
     *
     * @return list<array{id:int, nombre:string}>
     */
    public function buscar(Empleado $quien, string $categoria, string $texto): array
    {
        $q = self::normalizar($texto);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $palabras = explode(' ', $q);
        $supervisor = $categoria === 'supervisor';
        $res = [];
        foreach ($this->nombres() as [$id, $nombre, $clave, $esSupervisor]) {
            if ($id === $quien->id || $esSupervisor !== $supervisor) {
                continue;
            }
            foreach ($palabras as $w) {
                if (! str_contains($clave, $w)) {
                    continue 2;
                }
            }
            $res[] = [str_starts_with($clave, $q) ? 0 : 1, $clave, $id, $nombre];
        }
        sort($res);   // primero quien empieza con lo escrito, luego por nombre

        return array_map(fn ($r) => ['id' => $r[2], 'nombre' => $r[3]], array_slice($res, 0, self::MAX_RESULTADOS));
    }

    /**
     * Solo id y nombre de los activos (más el nombre normalizado y si es supervisor).
     * Se arma una vez y se guarda unos minutos: así cada letra no vuelve a consultar la plantilla.
     *
     * @return list<array{0:int, 1:string, 2:string, 3:bool}>
     */
    private function nombres(): array
    {
        return Cache::remember('votaciones.nombres', now()->addMinutes(10), function () {
            $jefes = $this->equipos->aCargo();

            return Empleado::query()->whereNull('no_vino_en_carga_id')->whereNotNull('nombre')
                ->toBase()->get(['id', 'nombre', 'numero_nomina'])
                ->map(fn ($e) => [(int) $e->id, $e->nombre, self::normalizar($e->nombre), isset($jefes[$e->numero_nomina])])
                ->all();
        });
    }

    public static function normalizar(string $s): string
    {
        return (string) Str::of($s)->ascii()->lower()->replaceMatches('/[^a-z0-9 ]+/', ' ')->squish();
    }
}
