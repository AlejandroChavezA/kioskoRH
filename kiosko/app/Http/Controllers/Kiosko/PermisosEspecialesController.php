<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Empleado;
use App\Models\PermisoEspecial;
use App\Services\Equipos;
use App\Services\PermisosEspeciales;
use App\Services\Vacaciones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Permisos por matrimonio y fallecimiento (cliente, diciembre 2026). El empleado elige el día; lo aprueba su jefe directo
 * en "Solicitudes de mi equipo" y el acta se lleva a RH, que la marca como recibida en el panel (Datos personales).
 * Sin jefe en la plantilla no se puede pedir aquí: lo pide en RH.
 */
class PermisosEspecialesController extends Controller
{
    public function __construct(private PermisosEspeciales $permisos, private Vacaciones $vacaciones) {}

    public function index(Request $request): JsonResponse
    {
        $e = $request->user('kiosko');
        $mios = PermisoEspecial::with('jefe')->where('empleado_id', $e->id)
            ->where(fn ($q) => $q->where('estado', PermisoEspecial::CON_JEFE)
                ->orWhere(fn ($q) => $q->where('estado', PermisoEspecial::APROBADO)->whereNull('documento_recibido_en'))
                ->orWhere('fecha_fin', '>=', now()->subDays(30)->toDateString()))
            ->latest('id')->limit(10)->get();

        return response()->json([
            'opciones' => $this->permisos->opciones($e),
            'tipos' => collect(config('kiosko.permisos_especiales'))->map(fn ($c) => ['dias' => max(1, $c['dias']), 'documento' => $c['documento'], 'dias_documento' => $c['dias_documento']]),
            'familiares' => PermisoEspecial::FAMILIARES,
            'jefe' => $this->vacaciones->jefeDe($e)?->nombre,
            'permisos' => $mios->map->datos()->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(PermisoEspecial::TIPOS))],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'familiar' => ['nullable', 'required_if:tipo,fallecimiento', Rule::in(PermisoEspecial::FAMILIARES)],
        ], ['tipo.*' => 'Elige el permiso.', 'fecha.*' => 'Elige el día.', 'familiar.*' => 'Elige quién falleció.']);
        $e = $request->user('kiosko');
        $tipo = $datos['tipo'];

        $jefe = $this->vacaciones->jefeDe($e);
        if (! $jefe) {
            return $this->error('No encontramos a tu jefe en la plantilla. Pide este permiso en RH.');
        }
        $dia = collect($this->permisos->opciones($e)[$tipo])->firstWhere('fecha', $datos['fecha']);
        if (! $dia) {
            return $this->error('Ese día no se puede elegir. Elige otro.');
        }
        if ($dia['ocupado']) {
            return $this->error("Ya tienes una solicitud ese día (folio {$dia['ocupado']}).");
        }

        $p = DB::transaction(function () use ($e, $tipo, $datos, $dia, $jefe) {
            $ultimo = end($dia['fechas']);
            $p = PermisoEspecial::create([
                'empleado_id' => $e->id, 'tipo' => $tipo, 'fechas' => $dia['fechas'], 'fecha_inicio' => $dia['fechas'][0], 'fecha_fin' => $ultimo,
                'familiar' => $tipo === 'fallecimiento' ? $datos['familiar'] : null, 'estado' => PermisoEspecial::CON_JEFE, 'jefe_empleado_id' => $jefe->id,
                'documento' => config("kiosko.permisos_especiales.{$tipo}.documento"), 'limite' => $this->permisos->limite($e, $tipo, $ultimo),
            ]);
            $p->forceFill(['folio' => 'ESP-'.str_pad((string) $p->id, 5, '0', STR_PAD_LEFT)])->save();

            return $p;
        });
        Bitacora::registrar('accion', 'Solicitó permiso especial', "{$p->folio}: ".PermisoEspecial::TIPOS[$tipo].', '.implode(', ', $p->fechas), $e->id);

        return response()->json($p->load('jefe')->datos(), 201);
    }

    /** Los de su gente: por aprobar y los últimos que resolvió */
    public function equipo(Request $request): JsonResponse
    {
        $e = $request->user('kiosko');
        if (app(Equipos::class)->aCargoDe($e) === 0 && ! PermisoEspecial::where('jefe_empleado_id', $e->id)->exists()) {
            return response()->json(['message' => 'Esta opción es para quien tiene personal a cargo.'], 403);
        }
        $base = PermisoEspecial::with(['empleado', 'jefe'])->where('jefe_empleado_id', $e->id);
        $fila = fn (PermisoEspecial $p) => $p->datos() + ['nombre' => $p->empleado->nombre, 'numero' => $p->empleado->numero_nomina, 'puesto' => $p->empleado->puesto];

        return response()->json([
            'pendientes' => (clone $base)->where('estado', PermisoEspecial::CON_JEFE)->orderBy('fecha_inicio')->get()->map($fila)->values(),
            'resueltas' => (clone $base)->where('estado', '!=', PermisoEspecial::CON_JEFE)->latest('jefe_resuelto_en')->latest('id')->limit(10)->get()->map($fila)->values(),
        ]);
    }

    public function autorizar(Request $request, PermisoEspecial $permiso): JsonResponse
    {
        return $this->resolver($request->user('kiosko'), $permiso, PermisoEspecial::APROBADO);
    }

    public function rechazar(Request $request, PermisoEspecial $permiso): JsonResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.*' => 'Elige el motivo del rechazo.']);

        return $this->resolver($request->user('kiosko'), $permiso, PermisoEspecial::RECHAZADO, $datos['motivo']);
    }

    private function resolver(Empleado $e, PermisoEspecial $p, string $estado, ?string $motivo = null): JsonResponse
    {
        if ($p->jefe_empleado_id !== $e->id) {
            return response()->json(['message' => 'Este permiso no es de tu equipo.'], 403);
        }
        if ($p->estado !== PermisoEspecial::CON_JEFE) {
            return response()->json(['message' => 'Este permiso ya se resolvió.'], 409);
        }
        $p->forceFill(['estado' => $estado, 'jefe_resuelto_en' => now(), 'jefe_motivo' => $motivo])->save();
        Bitacora::registrar('accion', ($motivo ? 'Rechazó' : 'Aprobó').' permiso especial como jefe directo', "{$p->folio}, empleado {$p->empleado->numero_nomina}".($motivo ? ". Motivo: {$motivo}" : ''), $e->id);

        return response()->json(['ok' => true, 'estado' => $p->estado]);
    }

    private function error(string $mensaje): JsonResponse
    {
        return response()->json(['message' => $mensaje], 422);
    }
}
