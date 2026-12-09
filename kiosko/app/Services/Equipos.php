<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Quién tiene gente a cargo. Sale de la columna "Clave Supervisor" de la plantilla:
 * cuenta cuántos empleados tienen como supervisor el número de nómina de cada persona.
 * Es la única diferencia entre empleados en el kiosco: quien tiene gente a cargo ve
 * "Solicitudes de mi equipo" y autoriza las vacaciones de su gente antes de que pasen a RH.
 */
class Equipos
{
    private ?array $aCargo = null;

    /** @return array<string, int> número de nómina del jefe => personas a cargo */
    public function aCargo(): array
    {
        return $this->aCargo ??= DB::table('empleados')->whereNotNull('clave_supervisor')
            ->whereNull('no_vino_en_carga_id')
            ->groupBy('clave_supervisor')->pluck(DB::raw('count(*)'), 'clave_supervisor')
            ->map(fn ($n) => (int) $n)->all();
    }

    public function aCargoDe(object $e): int
    {
        return $this->aCargo()[$e->numero_nomina] ?? 0;
    }
}
