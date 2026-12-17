<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\SolicitudVacaciones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Vacaciones y permisos sin goce de sueldo para RH. La aprobación del jefe directo es la final (cliente,
 * diciembre 2026): RH las ve como reporte. Solo aprueba o rechaza las de quien no tiene jefe en la plantilla (con_rh).
 */
class VacacionController extends Controller
{
    public const PARA_RH = [
        SolicitudVacaciones::CON_JEFE => 'Con el jefe',
        SolicitudVacaciones::CON_RH => 'Por revisar',
        SolicitudVacaciones::APROBADA => 'Aprobada',
        SolicitudVacaciones::RECHAZADA_JEFE => 'Rechazada por el jefe',
        SolicitudVacaciones::RECHAZADA_RH => 'Rechazada',
        SolicitudVacaciones::CANCELADA => 'Cancelada',
    ];

    public function index(): JsonResponse
    {
        $todas = SolicitudVacaciones::with(['empleado', 'jefe', 'rh'])->latest('id')->limit(500)->get();
        $activas = $todas->whereIn('estado', SolicitudVacaciones::ACTIVAS);

        return response()->json([
            'estados' => self::PARA_RH,
            'solicitudes' => $todas->map(function (SolicitudVacaciones $s) use ($activas) {
                $e = $s->empleado;
                // otras personas de la misma sección con fechas que se empalman
                $cruces = in_array($s->estado, [SolicitudVacaciones::CON_JEFE, SolicitudVacaciones::CON_RH], true) && $e->seccion
                    ? $activas->filter(fn ($o) => $o->id !== $s->id && $o->empleado_id !== $s->empleado_id
                        && $o->empleado->seccion === $e->seccion
                        && $o->fecha_inicio->lte($s->fecha_fin) && $o->fecha_fin->gte($s->fecha_inicio)
                        && array_intersect($o->diasPedidos(), $s->diasPedidos()) !== [])   // días sueltos: que de verdad coincida alguno
                        ->map(fn ($o) => ['nombre' => $o->empleado->nombre, 'inicio' => $o->fecha_inicio->format('Y-m-d'), 'fin' => $o->fecha_fin->format('Y-m-d'), 'fechas' => $o->diasPedidos(), 'estado' => self::PARA_RH[$o->estado]])
                        ->values()
                    : [];

                return [
                    'id' => $s->id,
                    'folio' => $s->folio,
                    'estado' => $s->estado,
                    ...$s->partes(),
                    'empleado' => ['numero' => $e->numero_nomina, 'nombre' => $e->nombre, 'puesto' => $e->puesto, 'seccion' => $e->seccion, 'turno' => $e->turno],
                    'inicio' => $s->fecha_inicio->format('Y-m-d'),
                    'fin' => $s->fecha_fin->format('Y-m-d'),
                    'regreso' => $s->regreso?->format('Y-m-d'),
                    'dias' => $s->dias,
                    'enviada' => $s->created_at->toIso8601String(),
                    'jefe' => $s->jefe?->nombre,
                    'jefe_resuelto_en' => $s->jefe_resuelto_en?->toIso8601String(),
                    'jefe_motivo' => $s->jefe_motivo,
                    'rh_quien' => $s->rh?->name,
                    'rh_resuelto_en' => $s->rh_resuelto_en?->toIso8601String(),
                    'rh_motivo' => $s->rh_motivo,
                    'cruces' => $cruces,
                ];
            })->values(),
        ]);
    }

    public function aprobar(Request $request, SolicitudVacaciones $solicitud): JsonResponse
    {
        if ($error = $this->porRevisar($solicitud)) {
            return $error;
        }
        $solicitud->forceFill(['estado' => SolicitudVacaciones::APROBADA, 'rh_user_id' => $request->user()->id, 'rh_resuelto_en' => now()])->save();
        Bitacora::registrar('accion', 'Aprobó vacaciones', "{$solicitud->folio}, empleado {$solicitud->empleado->numero_nomina}", $solicitud->empleado_id, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    public function rechazar(Request $request, SolicitudVacaciones $solicitud): JsonResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:500']], ['motivo.*' => 'Escribe el motivo para que el empleado sepa qué cambiar.']);
        if ($error = $this->porRevisar($solicitud)) {
            return $error;
        }
        $solicitud->forceFill(['estado' => SolicitudVacaciones::RECHAZADA_RH, 'rh_user_id' => $request->user()->id, 'rh_resuelto_en' => now(), 'rh_motivo' => $datos['motivo']])->save();
        Bitacora::registrar('accion', 'Rechazó vacaciones', "{$solicitud->folio}, empleado {$solicitud->empleado->numero_nomina}", $solicitud->empleado_id, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    private function porRevisar(SolicitudVacaciones $s): ?JsonResponse
    {
        if ($s->estado === SolicitudVacaciones::CON_JEFE) {
            return response()->json(['message' => 'Primero la tiene que autorizar su jefe directo.'], 409);
        }
        if ($s->estado !== SolicitudVacaciones::CON_RH) {
            return response()->json(['message' => 'Esta solicitud ya se resolvió.'], 409);
        }

        return null;
    }
}
