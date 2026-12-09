<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Empleado;
use App\Models\SolicitudVacaciones;
use App\Services\Equipos;
use App\Services\Vacaciones;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Vacaciones en el kiosco.
 * - El empleado pide sus fechas y firma con su número de seguro social.
 * - El saldo sale del archivo de saldos de vacaciones (ver Vacaciones::saldoDe); sin saldo cargado no se bloquea.
 * - Su jefe directo (Clave Supervisor) la autoriza o la rechaza desde "Solicitudes de mi equipo".
 * - Ya autorizada pasa a RH, que la aprueba en el panel. Sin jefe registrado, va directo a RH.
 */
class VacacionesController extends Controller
{
    public function __construct(private Vacaciones $vacaciones) {}

    /** Calendario y las solicitudes propias */
    public function index(Request $request): JsonResponse
    {
        $e = $this->yo($request);
        $mias = SolicitudVacaciones::with('jefe')->where('empleado_id', $e->id)->latest('id')->limit(30)->get();

        return response()->json([
            'calendario' => $this->vacaciones->calendario($e),
            'solicitudes' => $mias->map->paraEmpleado()->values(),
            'jefe' => $this->vacaciones->jefeDe($e)?->nombre,
            'saldo' => $this->vacaciones->saldoDe($e),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'inicio' => ['required', 'date_format:Y-m-d'],
            'fin' => ['required', 'date_format:Y-m-d', 'after_or_equal:inicio'],
            'nss' => ['required', 'string', 'regex:/^\d{11}$/'],
        ], [
            'fin.after_or_equal' => 'El último día no puede ser antes del primero.',
            'nss.*' => 'Firma con tu número de seguro social (11 dígitos).',
            '*.date_format' => 'Selecciona las fechas en el calendario.',
        ]);
        $e = $this->yo($request);

        // firma: el mismo NSS con el que entra. Los fallos cuentan para el bloqueo.
        $acceso = $e->acceso;
        if (! $acceso || ! $e->nssCoincide($datos['nss'])) {
            $quedan = $acceso?->registrarFallo() ?? 0;
            Bitacora::registrar('alerta', 'NSS incorrecto al firmar vacaciones', $quedan === 0 ? 'Acceso bloqueado' : null, $e->id);
            if ($quedan === 0) {
                Auth::guard('kiosko')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return response()->json(['message' => 'Demasiados intentos. Tu acceso se bloqueó '.config('kiosko.bloqueo_minutos').' minutos.', 'csrf' => csrf_token()], 423);
            }

            return response()->json(['message' => 'El número de seguro social no coincide. Te '.($quedan === 1 ? 'queda 1 intento.' : "quedan {$quedan} intentos.")], 422);
        }
        $acceso->forceFill(['intentos_fallidos' => 0])->save();

        $cal = $this->vacaciones->calendario($e);
        $inicio = CarbonImmutable::parse($datos['inicio']);
        $fin = CarbonImmutable::parse($datos['fin']);
        if ($datos['inicio'] < $cal['primer_dia'] || $datos['fin'] > $cal['ultimo_dia']) {
            return $this->error('Esas fechas ya no se pueden solicitar. Selecciona otras en el calendario.');
        }
        $cuenta = $this->vacaciones->contar($inicio, $fin, $cal['laborables']);
        if ($cuenta['bloqueados']) {
            return $this->error('En esas fechas no se autorizan vacaciones ('.mb_strtolower($cal['bloqueados'][$cuenta['bloqueados'][0]]).'). Selecciona otras.');
        }
        if ($cuenta['dias'] === 0) {
            return $this->error('Las fechas seleccionadas son días de descanso. Selecciona al menos un día laboral.');
        }
        // sin saldo cargado no se bloquea: RH lo revisa al aprobar
        $saldo = $this->vacaciones->saldoDe($e);
        if ($saldo !== null && $cuenta['dias'] > $saldo['disponibles']) {
            $disp = Vacaciones::dias(max(0, $saldo['disponibles']));

            return $this->error("Solicitaste {$cuenta['dias']} días y tienes {$disp} disponibles. Selecciona menos días.");
        }
        $empalme = SolicitudVacaciones::where('empleado_id', $e->id)->whereIn('estado', SolicitudVacaciones::ACTIVAS)
            ->where('fecha_inicio', '<=', $fin->format('Y-m-d'))->where('fecha_fin', '>=', $inicio->format('Y-m-d'))->first();
        if ($empalme) {
            return $this->error("Ya tienes una solicitud en esas fechas (folio {$empalme->folio}).");
        }

        $jefe = $this->vacaciones->jefeDe($e);
        $s = DB::transaction(function () use ($e, $inicio, $fin, $cuenta, $jefe) {
            $s = SolicitudVacaciones::create([
                'empleado_id' => $e->id,
                'fecha_inicio' => $inicio, 'fecha_fin' => $fin, 'dias' => $cuenta['dias'], 'regreso' => $cuenta['regreso'],
                'estado' => $jefe ? SolicitudVacaciones::CON_JEFE : SolicitudVacaciones::CON_RH,
                'jefe_empleado_id' => $jefe?->id,
            ]);
            $s->forceFill(['folio' => 'VAC-'.str_pad((string) $s->id, 5, '0', STR_PAD_LEFT)])->save();

            return $s;
        });
        Bitacora::registrar('accion', 'Solicitó vacaciones', "{$s->folio}: {$s->dias} días".($jefe ? ", pasa con su jefe {$jefe->numero_nomina}" : ', sin jefe registrado: pasa directo a RH'), $e->id);

        return response()->json($s->paraEmpleado() + ['jefe' => $jefe?->nombre], 201);
    }

    /** Solicitudes de la gente que tiene a cargo (solo jefes directos) */
    public function equipo(Request $request): JsonResponse
    {
        $e = $this->yo($request);
        if (! $this->esJefe($e)) {
            return response()->json(['message' => 'Esta opción es para quien tiene personal a cargo.'], 403);
        }

        $base = SolicitudVacaciones::with('empleado')->where('jefe_empleado_id', $e->id);
        $pendientes = (clone $base)->where('estado', SolicitudVacaciones::CON_JEFE)->orderBy('fecha_inicio')->get();
        $resueltas = (clone $base)->where('estado', '!=', SolicitudVacaciones::CON_JEFE)->latest('jefe_resuelto_en')->latest('id')->limit(10)->get();

        $fila = fn (SolicitudVacaciones $s) => [
            'id' => $s->id,
            'folio' => $s->folio,
            'nombre' => $s->empleado->nombre,
            'numero' => $s->empleado->numero_nomina,
            'puesto' => $s->empleado->puesto,
            'inicio' => $s->fecha_inicio->format('Y-m-d'),
            'fin' => $s->fecha_fin->format('Y-m-d'),
            'regreso' => $s->regreso?->format('Y-m-d'),
            'dias' => $s->dias,
            'enviada' => $s->created_at->format('Y-m-d'),
            'estado' => $s->estado,
            'estado_nombre' => match ($s->estado) {
                SolicitudVacaciones::CON_RH => 'Autorizaste. En RH',
                SolicitudVacaciones::APROBADA => 'Aprobada por RH',
                SolicitudVacaciones::RECHAZADA_JEFE => 'Rechazaste',
                SolicitudVacaciones::RECHAZADA_RH => 'Rechazada por RH',
                default => SolicitudVacaciones::PARA_EMPLEADO[$s->estado] ?? $s->estado,
            },
        ];

        return response()->json(['pendientes' => $pendientes->map($fila)->values(), 'resueltas' => $resueltas->map($fila)->values()]);
    }

    public function autorizar(Request $request, SolicitudVacaciones $solicitud): JsonResponse
    {
        $e = $this->yo($request);
        if ($error = $this->puedeResolver($e, $solicitud)) {
            return $error;
        }
        $solicitud->forceFill(['estado' => SolicitudVacaciones::CON_RH, 'jefe_resuelto_en' => now()])->save();
        Bitacora::registrar('accion', 'Autorizó vacaciones como jefe directo', "{$solicitud->folio}, empleado {$solicitud->empleado->numero_nomina}", $e->id);

        return response()->json(['ok' => true, 'estado' => $solicitud->estado]);
    }

    public function rechazar(Request $request, SolicitudVacaciones $solicitud): JsonResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.*' => 'Elige el motivo del rechazo.']);
        $e = $this->yo($request);
        if ($error = $this->puedeResolver($e, $solicitud)) {
            return $error;
        }
        $solicitud->forceFill(['estado' => SolicitudVacaciones::RECHAZADA_JEFE, 'jefe_resuelto_en' => now(), 'jefe_motivo' => $datos['motivo']])->save();
        Bitacora::registrar('accion', 'Rechazó vacaciones como jefe directo', "{$solicitud->folio}, empleado {$solicitud->empleado->numero_nomina}. Motivo: {$datos['motivo']}", $e->id);

        return response()->json(['ok' => true, 'estado' => $solicitud->estado]);
    }

    // ------------------------------------------------------------------

    private function yo(Request $request): Empleado
    {
        return $request->user('kiosko');
    }

    /** Tiene gente a cargo hoy, o aún le quedan solicitudes por resolver de antes */
    private function esJefe(Empleado $e): bool
    {
        return app(Equipos::class)->aCargoDe($e) > 0
            || SolicitudVacaciones::where('jefe_empleado_id', $e->id)->exists();
    }

    private function puedeResolver(Empleado $e, SolicitudVacaciones $s): ?JsonResponse
    {
        if ($s->jefe_empleado_id !== $e->id) {
            return response()->json(['message' => 'Esta solicitud no es de tu equipo.'], 403);
        }
        if ($s->estado !== SolicitudVacaciones::CON_JEFE) {
            return response()->json(['message' => 'Esta solicitud ya se resolvió.'], 409);
        }

        return null;
    }

    private function error(string $mensaje): JsonResponse
    {
        return response()->json(['message' => $mensaje], 422);
    }
}
