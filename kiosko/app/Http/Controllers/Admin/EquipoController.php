<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Empleado;
use Illuminate\Http\JsonResponse;

/**
 * Jefes y equipos según "Clave Supervisor". Solo lectura, para que el super admin revise
 * a quién le llegan las vacaciones de cada empleado. Se corrige en el Excel, no aquí.
 */
class EquipoController extends Controller
{
    public function index(): JsonResponse
    {
        $empleados = Empleado::whereNull('no_vino_en_carga_id')->where('planta', '!=', 'PRUEBA')
            ->get(['id', 'numero_nomina', 'nombre', 'puesto', 'seccion', 'clave_supervisor']);
        $porNumero = $empleados->keyBy('numero_nomina');

        $jefes = $empleados->filter(fn ($e) => $e->clave_supervisor && $porNumero->has($e->clave_supervisor))
            ->groupBy('clave_supervisor')->map(function ($equipo, $clave) use ($porNumero) {
                $j = $porNumero[$clave];

                return ['id' => $j->id, 'numero' => $j->numero_nomina, 'nombre' => $j->nombre, 'puesto' => $j->puesto, 'seccion' => $j->seccion, 'a_cargo' => $equipo->count()];
            })->sortByDesc('a_cargo')->values();

        $noEncontrado = $empleados->filter(fn ($e) => $e->clave_supervisor && ! $porNumero->has($e->clave_supervisor));

        return response()->json([
            'total' => $empleados->count(),
            'con_gente' => $jefes->count(),
            'sin_gente' => $empleados->count() - $jefes->count(),
            'sin_supervisor' => $empleados->whereNull('clave_supervisor')->count(),
            'supervisor_no_encontrado' => $noEncontrado->count(),
            // claves que no son de nadie en la plantilla (las vacaciones de esa gente van directo a RH)
            'claves_no_encontradas' => $noEncontrado->countBy('clave_supervisor')->sortDesc()->take(20)->map(fn ($n, $k) => ['clave' => (string) $k, 'empleados' => $n])->values(),
            'jefes' => $jefes,
        ]);
    }
}
