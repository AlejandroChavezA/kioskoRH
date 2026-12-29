<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Reporte;
use App\Support\Reportes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Reportes de "Te escuchamos": RH los contesta por escrito y los marca como resueltos; el empleado lo ve en el kiosco. */
class ReporteController extends Controller
{
    public function index(): JsonResponse
    {
        $todos = Reporte::with(['empleado', 'respuestas.user'])->vigentes(60)->latest('id')->limit(500)->get();
        $mes = Reporte::where('created_at', '>=', now()->startOfMonth())->selectRaw('tema, count(*) as total')->groupBy('tema')->pluck('total', 'tema');

        return response()->json([
            'reportes' => $todos->map(fn (Reporte $r) => $r->datos() + [
                'dias' => (int) $r->created_at->copy()->startOfDay()->diffInDays(today()),
                'empleado' => ['numero' => $r->empleado->numero_nomina, 'nombre' => $r->empleado->nombre, 'puesto' => $r->empleado->puesto, 'seccion' => $r->empleado->seccion, 'turno' => $r->empleado->turno],
            ])->values(),
            // reportes del mes por tema, de más a menos (Inicio)
            'por_tema' => $mes->map(fn ($n, $tema) => [Reportes::TEMAS[$tema][0] ?? $tema, (int) $n])->sortByDesc(1)->values(),
        ]);
    }

    public function responder(Request $request, Reporte $reporte): JsonResponse
    {
        $datos = $request->validate(['texto' => ['required', 'string', 'max:1000']], ['texto.max' => 'La respuesta puede tener hasta 1000 letras.', 'texto.*' => 'Escribe la respuesta antes de enviarla.']);
        if ($error = $this->abierto($reporte)) {
            return $error;
        }
        DB::transaction(function () use ($request, $reporte, $datos) {
            $reporte->respuestas()->create(['user_id' => $request->user()->id, 'texto' => $datos['texto']]);
            $reporte->forceFill(['estado' => Reporte::PROCESO, 'sin_leer' => true])->save();
        });
        Bitacora::registrar('accion', 'Respondió un reporte', $reporte->folio, $reporte->empleado_id, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    public function resolver(Request $request, Reporte $reporte): JsonResponse
    {
        if ($error = $this->abierto($reporte)) {
            return $error;
        }
        $reporte->forceFill(['estado' => Reporte::CERRADO, 'cerrado_en' => now(), 'cerrado_por' => $request->user()->id])->save();
        Bitacora::registrar('accion', 'Resolvió un reporte', $reporte->folio, $reporte->empleado_id, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    private function abierto(Reporte $r): ?JsonResponse
    {
        return $r->estado === Reporte::CERRADO ? response()->json(['message' => 'Este reporte ya está resuelto.'], 409) : null;
    }
}
