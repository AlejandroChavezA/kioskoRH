<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Empleado;
use App\Models\PersonalCaseta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** El super admin elige quién tiene el perfil caseta en el kiosco (cliente, diciembre 2026). */
class CasetaController extends Controller
{
    public function index(): JsonResponse
    {
        $personal = PersonalCaseta::with(['empleado', 'asignador'])->orderBy('id')->get();

        return response()->json(['personal' => $personal->map(fn (PersonalCaseta $p) => [
            'id' => $p->id,
            'numero' => $p->empleado->numero_nomina,
            'nombre' => $p->empleado->nombre,
            'puesto' => $p->empleado->puesto,
            'activo' => $p->empleado->no_vino_en_carga_id === null,
            'asignado' => $p->created_at?->toIso8601String(),
            'asignado_por' => $p->asignador?->name,
        ])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['numero' => ['required', 'string', 'regex:/^\d{1,12}$/']], ['numero.*' => 'Escribe el número de empleado.']);
        $digitos = (int) config('importacion.digitos_numero_nomina');
        $numero = ltrim($request->input('numero'), '0') ?: '0';
        $numero = $digitos > 0 ? str_pad($numero, $digitos, '0', STR_PAD_LEFT) : $request->input('numero');
        $e = Empleado::where('numero_nomina', $numero)->whereNull('no_vino_en_carga_id')->first();
        if (! $e) {
            return response()->json(['message' => 'No hay un empleado activo con ese número en la plantilla.'], 422);
        }
        if (PersonalCaseta::es($e)) {
            return response()->json(['message' => "{$e->nombre} ya tiene el perfil caseta."], 422);
        }
        PersonalCaseta::create(['empleado_id' => $e->id, 'asignado_por' => $request->user()->id]);
        Bitacora::registrar('config', 'Dio el perfil caseta', "{$e->nombre}, empleado {$e->numero_nomina}", $e->id, $request->user()->id);

        return response()->json(['ok' => true], 201);
    }

    public function destroy(Request $request, PersonalCaseta $caseta): JsonResponse
    {
        $e = $caseta->empleado;
        $caseta->delete();
        Bitacora::registrar('config', 'Quitó el perfil caseta', "{$e->nombre}, empleado {$e->numero_nomina}", $e->id, $request->user()->id);

        return response()->json(['ok' => true]);
    }
}
