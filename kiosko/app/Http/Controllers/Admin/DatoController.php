<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\SolicitudDato;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cambios de datos personales que pidieron en el kiosco (domicilio, teléfono, número de hijos).
 * RH los valida cuando la persona trae su documento (acta de nacimiento o comprobante de domicilio)
 * o los rechaza con motivo. Validar no cambia la plantilla: RH lo actualiza en su sistema y llega con el siguiente Excel.
 */
class DatoController extends Controller
{
    public function index(): JsonResponse
    {
        $todas = SolicitudDato::with(['empleado', 'rh'])
            ->where(fn ($q) => $q->where('estado', SolicitudDato::PENDIENTE)->orWhere('rh_resuelto_en', '>=', now()->subDays(30)))
            ->orderBy('id')->limit(500)->get();

        return response()->json([
            'datos' => array_map(fn ($d) => $d['nombre'], SolicitudDato::DATOS),
            'solicitudes' => $todas->map(fn (SolicitudDato $s) => [
                'id' => $s->id,
                'folio' => $s->folio,
                'estado' => $s->estado,
                'dato' => $s->dato,
                'dato_nombre' => SolicitudDato::DATOS[$s->dato]['nombre'] ?? $s->dato,
                'valor_anterior' => $s->valor_anterior,
                'valor_nuevo' => $s->valor_nuevo,
                'documento' => $s->documento,
                'limite' => $s->limite?->format('Y-m-d'),
                'vencida' => $s->vencida(),
                'empleado' => ['numero' => $s->empleado->numero_nomina, 'nombre' => $s->empleado->nombre, 'puesto' => $s->empleado->puesto, 'seccion' => $s->empleado->seccion, 'turno' => $s->empleado->turno],
                'pedida' => $s->created_at?->toIso8601String(),
                'rh_quien' => $s->rh?->name,
                'rh_resuelto_en' => $s->rh_resuelto_en?->toIso8601String(),
                'rh_motivo' => $s->rh_motivo,
            ])->values(),
        ]);
    }

    /** Trajo su documento (o no lleva) y RH ya lo actualizó en su sistema */
    public function validar(Request $request, SolicitudDato $solicitud): JsonResponse
    {
        if ($error = $this->pendiente($solicitud)) {
            return $error;
        }
        $solicitud->forceFill(['estado' => SolicitudDato::VALIDADA, 'rh_user_id' => $request->user()->id, 'rh_resuelto_en' => now()])->save();
        Bitacora::registrar('accion', 'Validó un cambio de datos personales', "{$solicitud->folio}: ".SolicitudDato::DATOS[$solicitud->dato]['nombre'].", empleado {$solicitud->empleado->numero_nomina}", $solicitud->empleado_id, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    public function rechazar(Request $request, SolicitudDato $solicitud): JsonResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:500']], ['motivo.*' => 'Escribe el motivo; la persona lo verá en el kiosco.']);
        if ($error = $this->pendiente($solicitud)) {
            return $error;
        }
        $solicitud->forceFill(['estado' => SolicitudDato::RECHAZADA, 'rh_user_id' => $request->user()->id, 'rh_resuelto_en' => now(), 'rh_motivo' => $datos['motivo']])->save();
        Bitacora::registrar('accion', 'Rechazó un cambio de datos personales', "{$solicitud->folio}: {$datos['motivo']}", $solicitud->empleado_id, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    private function pendiente(SolicitudDato $s): ?JsonResponse
    {
        return $s->estado === SolicitudDato::PENDIENTE ? null : response()->json(['message' => 'Esta solicitud ya se resolvió.'], 409);
    }
}
