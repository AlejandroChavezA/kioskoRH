<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\LicenciaMaternidad;
use App\Models\PermisoEspecial;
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

        // actas de matrimonio o defunción de los permisos ya aprobados por el jefe
        $actas = PermisoEspecial::with(['empleado', 'jefe', 'rh'])->where('estado', PermisoEspecial::APROBADO)
            ->where(fn ($q) => $q->whereNull('documento_recibido_en')->orWhere('documento_recibido_en', '>=', now()->subDays(30)))
            ->orderBy('limite')->limit(500)->get();

        return response()->json([
            'maternidad' => LicenciaMaternidad::with(['empleado', 'rh'])
                ->where(fn ($q) => $q->where('estado', LicenciaMaternidad::EN_RH)
                    ->orWhere(fn ($q) => $q->where('estado', LicenciaMaternidad::REGISTRADA)->where('fin', '>=', now()->subDays(30)->toDateString())))
                ->orderBy('inicio')->limit(500)->get()
                ->map(fn (LicenciaMaternidad $m) => $m->datos() + [
                    'empleado' => ['numero' => $m->empleado->numero_nomina, 'nombre' => $m->empleado->nombre, 'puesto' => $m->empleado->puesto],
                    'registrada' => $m->registrada_en?->toIso8601String(), 'rh_quien' => $m->rh?->name,
                ])->values(),
            'actas' => $actas->map(fn (PermisoEspecial $p) => $p->datos() + [
                'vencida' => $p->vencida(),
                'empleado' => ['numero' => $p->empleado->numero_nomina, 'nombre' => $p->empleado->nombre, 'puesto' => $p->empleado->puesto],
                'recibida' => $p->documento_recibido_en?->toIso8601String(),
                'rh_quien' => $p->rh?->name,
            ])->values(),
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

    /** La persona trajo el acta de su permiso por matrimonio o fallecimiento */
    public function acta(Request $request, PermisoEspecial $permiso): JsonResponse
    {
        if (! $permiso->faltaDocumento()) {
            return response()->json(['message' => 'Esa acta ya se recibió o el permiso no está aprobado.'], 409);
        }
        $permiso->forceFill(['documento_recibido_en' => now(), 'rh_user_id' => $request->user()->id])->save();
        Bitacora::registrar('accion', 'Recibió el acta de un permiso especial', "{$permiso->folio}: {$permiso->documento}, empleado {$permiso->empleado->numero_nomina}", $permiso->empleado_id, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    /** Trajo su incapacidad: RH registra (o corrige) las fechas que dio el IMSS */
    public function maternidad(Request $request, LicenciaMaternidad $licencia): JsonResponse
    {
        $datos = $request->validate([
            'inicio' => ['required', 'date_format:Y-m-d'],
            'fin' => ['required', 'date_format:Y-m-d', 'after:inicio'],
        ], ['inicio.*' => 'Escribe la fecha de inicio de la incapacidad.', 'fin.after' => 'La fecha en que termina debe ser después del inicio.', 'fin.*' => 'Escribe la fecha en que termina la incapacidad.']);
        if ($licencia->estado === LicenciaMaternidad::CANCELADA) {
            return response()->json(['message' => 'La empleada canceló esta solicitud.'], 409);
        }
        $licencia->forceFill($datos + ['estado' => LicenciaMaternidad::REGISTRADA, 'registrada_en' => now(), 'rh_user_id' => $request->user()->id])->save();
        Bitacora::registrar('accion', 'Registró una licencia de maternidad', "{$licencia->folio}: del {$datos['inicio']} al {$datos['fin']}, empleado {$licencia->empleado->numero_nomina}", $licencia->empleado_id, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    private function pendiente(SolicitudDato $s): ?JsonResponse
    {
        return $s->estado === SolicitudDato::PENDIENTE ? null : response()->json(['message' => 'Esta solicitud ya se resolvió.'], 409);
    }
}
