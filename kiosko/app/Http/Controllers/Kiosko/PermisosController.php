<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Empleado;
use App\Models\PermisoHoras;
use App\Services\Equipos;
use App\Services\PermisosHoras;
use App\Services\Vacaciones;
use App\Support\Turnos;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Permisos por horas (cliente, diciembre 2026): llegar tarde o salir temprano. El empleado elige el día, la hora
 * (sale de su horario) y el motivo; lo aprueba o lo rechaza su jefe directo en "Solicitudes de mi equipo".
 * Sin jefe en la plantilla no se puede pedir aquí: lo pide en RH.
 */
class PermisosController extends Controller
{
    public function __construct(private PermisosHoras $permisos, private Vacaciones $vacaciones) {}

    public function index(Request $request): JsonResponse
    {
        $e = $request->user('kiosko');
        $mios = PermisoHoras::with('jefe')->where('empleado_id', $e->id)
            ->where(fn ($q) => $q->where('estado', PermisoHoras::CON_JEFE)->orWhere('fecha', '>=', now()->subDays(30)->toDateString()))
            ->latest('id')->limit(10)->get();

        return response()->json([
            'opciones' => $this->permisos->opciones($e),
            'horario' => Turnos::de($e->turno)['horario'],
            'jefe' => $this->vacaciones->jefeDe($e)?->nombre,
            'motivos' => PermisoHoras::MOTIVOS,
            'permisos' => $mios->map->datos()->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(PermisoHoras::TIPOS))],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'minutos' => ['required', 'integer'],
            'motivo' => ['required', Rule::in(PermisoHoras::MOTIVOS)],
        ], ['tipo.*' => 'Elige el permiso.', 'fecha.*' => 'Elige el día.', 'minutos.*' => 'Elige la hora.', 'motivo.*' => 'Elige el motivo.']);
        $e = $request->user('kiosko');

        $jefe = $this->vacaciones->jefeDe($e);
        if (! $jefe) {
            return $this->error('No encontramos a tu jefe en la plantilla. Pide este permiso en RH.');
        }
        $dia = collect($this->permisos->opciones($e)[$datos['tipo']])->firstWhere('fecha', $datos['fecha']);
        if (! $dia) {
            return $this->error('Ese día ya no se puede elegir. Elige otro.');
        }
        if ($dia['ocupado']) {
            return $this->error('Ya pediste '.mb_strtolower(PermisoHoras::TIPOS[$datos['tipo']])." ese día (folio {$dia['ocupado']}).");
        }
        $hora = collect($dia['horas'])->firstWhere('minutos', (int) $datos['minutos']);
        if (! $hora) {
            return $this->error('Esa hora ya pasó o no se puede elegir. Elige otra.');
        }

        $horario = PermisosHoras::horario($e->turno);
        $p = DB::transaction(function () use ($e, $datos, $hora, $horario, $jefe) {
            $p = PermisoHoras::create([
                'empleado_id' => $e->id, 'tipo' => $datos['tipo'], 'fecha' => $datos['fecha'], 'minutos' => $hora['minutos'],
                'hora' => $hora['hora'], 'momento' => PermisosHoras::momento($horario, $datos['tipo'], CarbonImmutable::parse($datos['fecha']), $hora['minutos']),
                'horario' => Turnos::de($e->turno)['horario'], 'motivo' => $datos['motivo'], 'estado' => PermisoHoras::CON_JEFE, 'jefe_empleado_id' => $jefe->id,
            ]);
            $p->forceFill(['folio' => 'PER-'.str_pad((string) $p->id, 5, '0', STR_PAD_LEFT)])->save();

            return $p;
        });
        Bitacora::registrar('accion', 'Solicitó permiso por horas', "{$p->folio}: ".PermisoHoras::TIPOS[$p->tipo]." el {$datos['fecha']}".($p->hora ? ", {$p->hora}" : '').". Motivo: {$p->motivo}", $e->id);

        return response()->json($p->load('jefe')->datos(), 201);
    }

    /** Los de su gente: por aprobar y los últimos que resolvió */
    public function equipo(Request $request): JsonResponse
    {
        $e = $request->user('kiosko');
        if (app(Equipos::class)->aCargoDe($e) === 0 && ! PermisoHoras::where('jefe_empleado_id', $e->id)->exists()) {
            return response()->json(['message' => 'Esta opción es para quien tiene personal a cargo.'], 403);
        }
        $base = PermisoHoras::with(['empleado', 'jefe'])->where('jefe_empleado_id', $e->id);
        $fila = fn (PermisoHoras $p) => $p->datos() + [
            'nombre' => $p->empleado->nombre, 'numero' => $p->empleado->numero_nomina, 'puesto' => $p->empleado->puesto,
            'estado_jefe' => match ($p->estado) {
                PermisoHoras::APROBADO => 'Aprobaste', PermisoHoras::RECHAZADO => 'Rechazaste', default => 'Por aprobar'
            },
        ];

        return response()->json([
            'pendientes' => (clone $base)->where('estado', PermisoHoras::CON_JEFE)->orderBy('fecha')->orderBy('momento')->get()->map($fila)->values(),
            'resueltas' => (clone $base)->where('estado', '!=', PermisoHoras::CON_JEFE)->latest('jefe_resuelto_en')->latest('id')->limit(10)->get()->map($fila)->values(),
        ]);
    }

    public function autorizar(Request $request, PermisoHoras $permiso): JsonResponse
    {
        $e = $request->user('kiosko');
        if ($error = $this->puedeResolver($e, $permiso)) {
            return $error;
        }
        $permiso->forceFill(['estado' => PermisoHoras::APROBADO, 'jefe_resuelto_en' => now()])->save();
        Bitacora::registrar('accion', 'Aprobó permiso por horas como jefe directo', "{$permiso->folio}, empleado {$permiso->empleado->numero_nomina}", $e->id);

        return response()->json(['ok' => true, 'estado' => $permiso->estado]);
    }

    public function rechazar(Request $request, PermisoHoras $permiso): JsonResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.*' => 'Elige el motivo del rechazo.']);
        $e = $request->user('kiosko');
        if ($error = $this->puedeResolver($e, $permiso)) {
            return $error;
        }
        $permiso->forceFill(['estado' => PermisoHoras::RECHAZADO, 'jefe_resuelto_en' => now(), 'jefe_motivo' => $datos['motivo']])->save();
        Bitacora::registrar('accion', 'Rechazó permiso por horas como jefe directo', "{$permiso->folio}, empleado {$permiso->empleado->numero_nomina}. Motivo: {$datos['motivo']}", $e->id);

        return response()->json(['ok' => true, 'estado' => $permiso->estado]);
    }

    private function puedeResolver(Empleado $e, PermisoHoras $p): ?JsonResponse
    {
        if ($p->jefe_empleado_id !== $e->id) {
            return response()->json(['message' => 'Este permiso no es de tu equipo.'], 403);
        }
        if ($p->estado !== PermisoHoras::CON_JEFE) {
            return response()->json(['message' => 'Este permiso ya se resolvió.'], 409);
        }

        return null;
    }

    private function error(string $mensaje): JsonResponse
    {
        return response()->json(['message' => $mensaje], 422);
    }
}
