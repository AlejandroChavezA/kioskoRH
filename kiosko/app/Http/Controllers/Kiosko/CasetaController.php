<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Empleado;
use App\Models\PermisoHoras;
use App\Models\PersonalCaseta;
use App\Models\ReporteGafete;
use App\Support\Turnos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Perfil caseta (cliente, diciembre 2026). Ve quién perdió su gafete o su tarjeta de acceso (viene sin él), y cuando
 * Laborales marca que ya se pagó, avisa que la reposición está lista (a la persona le sale en el kiosco) y la entrega.
 * De la persona solo ve nombre, número, puesto, área y turno.
 */
class CasetaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->soloCaseta($request);
        $dias = (int) config('kiosko.caseta.dias_entregados', 15);
        $gafetes = ReporteGafete::with(['empleado', 'listoPor', 'entregadoPor'])->vigentes($dias)
            ->latest('id')->limit(300)->get();

        // permisos por horas aprobados por su jefe: los de hoy y los de la madrugada siguiente (los turnos de noche
        // salen o llegan después de las 24:00; a las 6:00 ya terminaron todos)
        $hoy = now()->startOfDay();
        $permisos = PermisoHoras::with(['empleado', 'jefe'])->where('estado', PermisoHoras::APROBADO)
            ->where(fn ($q) => $q->whereBetween('momento', [$hoy, $hoy->copy()->addDay()->setTime(6, 0)])
                ->orWhere(fn ($w) => $w->whereNull('momento')->where('fecha', $hoy->toDateString())))
            ->orderBy('momento')->limit(300)->get();

        return response()->json([
            'permisos' => $permisos->map(fn (PermisoHoras $p) => $p->datos() + ['momento' => $p->momento?->format('Y-m-d H:i'), 'empleado' => $this->persona($p->empleado)])->values(),
            'dias_entregados' => $dias,
            'gafetes' => $gafetes->map(fn (ReporteGafete $r) => [
                'id' => $r->id,
                'folio' => $r->folio,
                'que' => $r->que,
                'que_nombre' => ReporteGafete::QUE[$r->que][1] ?? $r->que,
                'estado' => $r->estado,
                'reportado' => $r->created_at?->toIso8601String(),
                'pagado' => $r->pagado_en?->toIso8601String(),
                'listo' => $r->listo_en?->toIso8601String(),
                'listo_quien' => $r->listoPor?->nombre,
                'entregado' => $r->entregado_en?->toIso8601String(),
                'entregado_quien' => $r->entregadoPor?->nombre,
                'empleado' => $this->persona($r->empleado),
            ])->values(),
        ]);
    }

    /** Ya tiene la reposición: a la persona le sale el aviso en cada inicio de sesión hasta que la recoja */
    public function listo(Request $request, ReporteGafete $reporte): JsonResponse
    {
        $yo = $this->soloCaseta($request);
        if ($reporte->estado !== ReporteGafete::PAGADO) {
            return response()->json(['message' => $this->noSePuede($reporte)], 409);
        }
        $reporte->forceFill(['estado' => ReporteGafete::LISTO, 'listo_en' => now(), 'listo_empleado_id' => $yo->id])->save();
        Bitacora::registrar('accion', 'Caseta avisó que el gafete está listo', "{$reporte->folio}, empleado {$reporte->empleado->numero_nomina}", $yo->id);

        return response()->json(['ok' => true]);
    }

    /** Se lo dio. Puede ser sin el aviso previo, si la persona llega antes */
    public function entregado(Request $request, ReporteGafete $reporte): JsonResponse
    {
        $yo = $this->soloCaseta($request);
        if (! in_array($reporte->estado, [ReporteGafete::PAGADO, ReporteGafete::LISTO], true)) {
            return response()->json(['message' => $this->noSePuede($reporte)], 409);
        }
        $reporte->forceFill(['estado' => ReporteGafete::ENTREGADO, 'entregado_en' => now(), 'entregado_empleado_id' => $yo->id])->save();
        Bitacora::registrar('accion', 'Caseta entregó un gafete', "{$reporte->folio}, empleado {$reporte->empleado->numero_nomina}", $yo->id);

        return response()->json(['ok' => true]);
    }

    /** De la persona, caseta solo ve esto */
    private function persona(Empleado $e): array
    {
        return ['numero' => $e->numero_nomina, 'nombre' => $e->nombre, 'puesto' => $e->puesto, 'seccion' => $e->seccion, 'turno' => Turnos::de($e->turno)['nombre']];
    }

    private function soloCaseta(Request $request): Empleado
    {
        $yo = $request->user('kiosko');
        abort_unless(PersonalCaseta::es($yo), 403, 'Esta opción es solo para el personal de caseta.');

        return $yo;
    }

    private function noSePuede(ReporteGafete $r): string
    {
        return match ($r->estado) {
            ReporteGafete::PENDIENTE, ReporteGafete::PAGO_SOLICITADO => 'Todavía no está pagado en Laborales.',
            ReporteGafete::ENTREGADO => 'Ya se había entregado.',
            default => 'Ya se había avisado que está listo.',
        };
    }
}
