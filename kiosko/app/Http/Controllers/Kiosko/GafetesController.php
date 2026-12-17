<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\ReporteGafete;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** "Te escuchamos → Gafete y acceso" (cliente, diciembre 2026): reporta que perdió su gafete o su tarjeta de acceso. */
class GafetesController extends Controller
{
    /** Sus reportes: los que siguen en trámite y los entregados en los últimos 30 días */
    public function index(Request $request): JsonResponse
    {
        $mios = ReporteGafete::where('empleado_id', $request->user('kiosko')->id)->vigentes(30)
            ->latest('id')->limit(10)->get();

        return response()->json(['reportes' => $mios->map->paraEmpleado()->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate(['que' => ['required', Rule::in(array_keys(ReporteGafete::QUE))]], ['que.*' => 'Selecciona qué perdiste.']);
        $e = $request->user('kiosko');

        // uno a la vez: mientras no se lo entreguen, ya está reportado
        $abierto = ReporteGafete::where('empleado_id', $e->id)->whereIn('estado', ReporteGafete::ABIERTOS)->first();
        if ($abierto) {
            return response()->json(['message' => match ($abierto->estado) {
                ReporteGafete::PENDIENTE => "Ya lo reportaste y RH aún no lo atiende (folio {$abierto->folio}).",
                ReporteGafete::LISTO => "Tu reposición ya está lista: pasa a caseta por ella (folio {$abierto->folio}).",
                default => "Ya lo reportaste y sigue en trámite (folio {$abierto->folio}).",
            }], 422);
        }

        $r = DB::transaction(function () use ($e, $datos) {
            $r = ReporteGafete::create(['empleado_id' => $e->id, 'que' => $datos['que'], 'estado' => ReporteGafete::PENDIENTE]);
            $r->forceFill(['folio' => 'GAF-'.str_pad((string) $r->id, 5, '0', STR_PAD_LEFT)])->save();

            return $r;
        });
        Bitacora::registrar('accion', 'Reportó pérdida de gafete o acceso', "{$r->folio}: ".ReporteGafete::QUE[$r->que][1], $e->id);

        return response()->json($r->paraEmpleado(), 201);
    }
}
