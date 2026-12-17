<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\ReporteGafete;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Gafetes y tarjetas de acceso perdidos (cliente, diciembre 2026). RH ve los reportes del kiosco, hace la solicitud
 * de pago para reponerlos y la marca como hecha; cuando la persona paga en Laborales, marca que ya se pagó y pasa
 * a caseta, que avisa que está listo y lo entrega. El empleado ve cada paso en "Mis reportes".
 */
class GafeteController extends Controller
{
    public function index(): JsonResponse
    {
        $todos = ReporteGafete::with(['empleado', 'rh', 'pagadoPor', 'listoPor', 'entregadoPor'])->vigentes(30)
            ->orderBy('id')->limit(500)->get();

        return response()->json([
            'reportes' => $todos->map(fn (ReporteGafete $r) => [
                'id' => $r->id,
                'folio' => $r->folio,
                'estado' => $r->estado,
                'que' => $r->que,
                'que_nombre' => ReporteGafete::QUE[$r->que][1] ?? $r->que,
                'empleado' => ['numero' => $r->empleado->numero_nomina, 'nombre' => $r->empleado->nombre, 'puesto' => $r->empleado->puesto, 'seccion' => $r->empleado->seccion, 'turno' => $r->empleado->turno],
                'reportado' => $r->created_at?->toIso8601String(),
                'rh_quien' => $r->rh?->name,
                'rh_resuelto_en' => $r->rh_resuelto_en?->toIso8601String(),
                'pagado_en' => $r->pagado_en?->toIso8601String(),
                'pagado_quien' => $r->pagadoPor?->name,
                'listo_en' => $r->listo_en?->toIso8601String(),
                'listo_quien' => $r->listoPor?->nombre,
                'entregado_en' => $r->entregado_en?->toIso8601String(),
                'entregado_quien' => $r->entregadoPor?->nombre,
            ])->values(),
        ]);
    }

    /** RH ya hizo la solicitud de pago para reponerlo */
    public function pagoSolicitado(Request $request, ReporteGafete $reporte): JsonResponse
    {
        if ($reporte->estado !== ReporteGafete::PENDIENTE) {
            return response()->json(['message' => 'Este reporte ya se atendió.'], 409);
        }
        $reporte->forceFill(['estado' => ReporteGafete::PAGO_SOLICITADO, 'rh_user_id' => $request->user()->id, 'rh_resuelto_en' => now()])->save();
        Bitacora::registrar('accion', 'Hizo la solicitud de pago de un gafete', "{$reporte->folio}, empleado {$reporte->empleado->numero_nomina}", $reporte->empleado_id, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    /** La persona ya pagó la reposición en Laborales: pasa a caseta */
    public function pagado(Request $request, ReporteGafete $reporte): JsonResponse
    {
        if ($reporte->estado !== ReporteGafete::PAGO_SOLICITADO) {
            return response()->json(['message' => $reporte->estado === ReporteGafete::PENDIENTE ? 'Primero haz la solicitud de pago.' : 'Este reporte ya se marcó como pagado.'], 409);
        }
        $reporte->forceFill(['estado' => ReporteGafete::PAGADO, 'pagado_user_id' => $request->user()->id, 'pagado_en' => now()])->save();
        Bitacora::registrar('accion', 'Marcó un gafete como pagado', "{$reporte->folio}, empleado {$reporte->empleado->numero_nomina}", $reporte->empleado_id, $request->user()->id);

        return response()->json(['ok' => true]);
    }
}
