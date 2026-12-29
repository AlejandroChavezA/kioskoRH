<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Empleado;
use App\Models\SolicitudVacaciones;
use App\Services\Equipos;
use App\Services\PermisosEspeciales;
use App\Services\Vacaciones;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Vacaciones en el kiosco.
 * - El empleado toca cada día que quiere (uno por uno, pueden no ser seguidos) y firma con su número de seguro social.
 *   También se acepta un periodo (inicio y fin): cuenta sus días laborables, como antes.
 * - El saldo sale del archivo de saldos de vacaciones (ver Vacaciones::saldoDe); sin saldo cargado no se bloquea.
 * - Si no le alcanzan los días, puede pedir el resto sin goce de sueldo: primero se usan sus días de vacaciones
 *   (enteros) y lo que falta va sin goce. Pide 3 y tiene 2 → 2 de vacaciones y 1 sin goce.
 * - Con `tipo: sin_goce` es un permiso sin goce de sueldo: todos los días sin goce aunque tenga vacaciones
 *   (para no gastarlas). Mismo calendario, misma firma y mismo camino con su jefe.
 * - Su jefe directo (Clave Supervisor) la aprueba o la rechaza desde "Solicitudes de mi equipo", y con eso
 *   queda aprobada: solo se piden días que sí tiene (cliente, diciembre 2026). RH la ve en su reporte del panel.
 * - Sin jefe registrado, va directo a RH, que la aprueba en el panel.
 */
class VacacionesController extends Controller
{
    /** Días que se pueden pedir en una sola solicitud */
    private const MAX_DIAS = 60;

    public function __construct(private Vacaciones $vacaciones) {}

    /** Calendario y las solicitudes propias */
    public function index(Request $request): JsonResponse
    {
        $e = $this->yo($request);
        $mias = SolicitudVacaciones::with(['jefe', 'empleado'])->where('empleado_id', $e->id)->latest('id')->limit(30)->get();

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
            'fechas' => ['required_without:inicio', 'array', 'min:1', 'max:'.self::MAX_DIAS],
            'fechas.*' => ['date_format:Y-m-d', 'distinct'],
            'inicio' => ['required_without:fechas', 'date_format:Y-m-d'],
            'fin' => ['required_with:inicio', 'date_format:Y-m-d', 'after_or_equal:inicio'],
            'nss' => ['required', 'string', 'regex:/^\d{11}$/'],
            'sin_goce' => ['nullable', 'boolean'], // aceptó que los días que no alcanzan vayan sin goce de sueldo
            'tipo' => ['nullable', Rule::in(['vacaciones', 'sin_goce'])], // sin_goce: permiso sin goce de sueldo; no usa sus vacaciones
        ], [
            'fin.after_or_equal' => 'El último día no puede ser antes del primero.',
            'fechas.required_without' => 'Selecciona en el calendario los días que quieres.',
            'fechas.max' => 'Puedes solicitar hasta '.self::MAX_DIAS.' días a la vez.',
            'fechas.*.distinct' => 'Seleccionaste el mismo día dos veces.',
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
        $cuenta = isset($datos['fechas'])
            ? $this->vacaciones->contarDias($datos['fechas'], $cal['laborables'])
            : $this->vacaciones->contar(CarbonImmutable::parse($datos['inicio']), CarbonImmutable::parse($datos['fin']), $cal['laborables']);
        $primero = $cuenta['fechas'][0] ?? $datos['inicio'] ?? null;
        $ultimo = $cuenta['fechas'] ? end($cuenta['fechas']) : ($datos['fin'] ?? null);
        if ($cuenta['bloqueados']) {
            return $this->error('En esas fechas no se autorizan vacaciones ('.mb_strtolower($cal['bloqueados'][$cuenta['bloqueados'][0]]).'). Selecciona otras.');
        }
        if (! empty($cuenta['no_laborables'])) {
            return $this->error('Seleccionaste un día de descanso o festivo. Selecciona solo días que trabajas.');
        }
        if ($cuenta['dias'] === 0) {
            return $this->error('Las fechas seleccionadas son días de descanso. Selecciona al menos un día laboral.');
        }
        if ($primero < $cal['primer_dia'] || $ultimo > $cal['ultimo_dia']) {
            return $this->error('Esas fechas ya no se pueden solicitar. Selecciona otras en el calendario.');
        }
        $inicio = CarbonImmutable::parse($primero);
        $fin = CarbonImmutable::parse($ultimo);
        // no más días de vacaciones de los que tiene (sin saldo cargado no se bloquea). Si no le alcanzan y aceptó,
        // primero se usan sus días (enteros) y el resto va sin goce de sueldo.
        // Permiso sin goce de sueldo (cliente, dic. 2026): lo elige aunque tenga vacaciones, para no gastarlas.
        // Todos los días van sin goce y no toca su saldo.
        if (($datos['tipo'] ?? null) === 'sin_goce') {
            $conGoce = 0;
        } else {
            $sinGoce = (bool) ($datos['sin_goce'] ?? false);
            $saldo = $this->vacaciones->saldoDe($e);
            $alcanza = $saldo === null || $cuenta['dias'] <= $saldo['disponibles'];
            if (! $alcanza && ! $sinGoce) {
                $disp = Vacaciones::dias(max(0, $saldo['disponibles']));

                return $this->error("Solicitaste {$cuenta['dias']} días y tienes {$disp} disponibles. Selecciona menos días o solicita los que faltan sin goce de sueldo.");
            }
            if ($sinGoce && $saldo === null) {
                return $this->error('Tu saldo no está disponible por ahora. Solicita esas fechas como vacaciones.');
            }
            if ($sinGoce && $alcanza) {
                return $this->error('Te alcanzan tus días de vacaciones para esas fechas. Solicítalas como vacaciones.');
            }
            $conGoce = $alcanza ? $cuenta['dias'] : (int) floor(round(max(0, $saldo['disponibles']), 2));
        }
        $partes = [
            'dias_sin_goce' => $cuenta['dias'] - $conGoce,
            'vacaciones_hasta' => $conGoce > 0 ? $cuenta['fechas'][$conGoce - 1] : null,
            'sin_goce_desde' => $conGoce < $cuenta['dias'] ? $cuenta['fechas'][$conGoce] : null,
        ];
        // empalme: alguno de los días ya está en otra solicitud activa (los días sueltos pueden intercalarse con otra)
        $empalme = SolicitudVacaciones::with('empleado')->where('empleado_id', $e->id)->whereIn('estado', SolicitudVacaciones::ACTIVAS)
            ->where('fecha_inicio', '<=', $fin->format('Y-m-d'))->where('fecha_fin', '>=', $inicio->format('Y-m-d'))->get()
            ->first(fn (SolicitudVacaciones $o) => array_intersect($o->diasPedidos(), $cuenta['fechas']) !== []);
        if ($empalme) {
            return $this->error("Ya tienes una solicitud en esas fechas (folio {$empalme->folio}).");
        }
        if ($especial = PermisosEspeciales::enFechas($e, $cuenta['fechas'])) {
            return $this->error("Ya tienes un permiso en esas fechas (folio {$especial->folio}).");
        }

        $jefe = $this->vacaciones->jefeDe($e);
        $s = DB::transaction(function () use ($e, $partes, $inicio, $fin, $cuenta, $jefe) {
            $s = SolicitudVacaciones::create($partes + [
                'empleado_id' => $e->id,
                'fecha_inicio' => $inicio, 'fecha_fin' => $fin, 'fechas' => $cuenta['fechas'], 'dias' => $cuenta['dias'], 'regreso' => $cuenta['regreso'],
                'estado' => $jefe ? SolicitudVacaciones::CON_JEFE : SolicitudVacaciones::CON_RH,
                'jefe_empleado_id' => $jefe?->id,
            ]);
            $s->forceFill(['folio' => 'VAC-'.str_pad((string) $s->id, 5, '0', STR_PAD_LEFT)])->save();

            return $s;
        });
        Bitacora::registrar('accion', 'Solicitó '.mb_strtolower(SolicitudVacaciones::TIPOS[$s->tipo]), "{$s->folio}: {$s->dias} días".($s->dias_sin_goce ? " ({$s->dias_sin_goce} sin goce de sueldo)" : '').($jefe ? ", pasa con su jefe {$jefe->numero_nomina}" : ', sin jefe registrado: pasa directo a RH'), $e->id);

        return response()->json($s->paraEmpleado() + ['jefe' => $jefe?->nombre], 201);
    }

    /**
     * El empleado cancela su propia solicitud mientras nadie la ha aprobado (con su jefe, o con RH si no tiene jefe).
     * Ya aprobada o rechazada no se puede: lo ve con su supervisor o con RH. Los días quedan libres otra vez.
     */
    public function cancelar(Request $request, SolicitudVacaciones $solicitud): JsonResponse
    {
        $e = $this->yo($request);
        if ($solicitud->empleado_id !== $e->id) {
            return response()->json(['message' => 'Esta solicitud no es tuya.'], 403);
        }
        if (! in_array($solicitud->estado, [SolicitudVacaciones::CON_JEFE, SolicitudVacaciones::CON_RH], true)) {
            return response()->json(['message' => $solicitud->estado === SolicitudVacaciones::APROBADA
                ? 'Esta solicitud ya está aprobada y ya no se puede cancelar aquí. Habla con tu supervisor o con RH.'
                : 'Esta solicitud ya no está en proceso.'], 409);
        }
        $solicitud->forceFill(['estado' => SolicitudVacaciones::CANCELADA])->save();
        Bitacora::registrar('accion', 'Canceló su solicitud de '.mb_strtolower(SolicitudVacaciones::TIPOS[$solicitud->tipo]), $solicitud->folio, $e->id);

        return response()->json(['ok' => true, 'estado' => $solicitud->estado]);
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
            ...$s->partes(),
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
                SolicitudVacaciones::CON_RH => 'En RH',
                SolicitudVacaciones::APROBADA => $s->rh_resuelto_en ? 'Aprobada por RH' : 'Aprobaste',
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
        // la aprobación del jefe es la final; RH la ve en su reporte
        $solicitud->forceFill(['estado' => SolicitudVacaciones::APROBADA, 'jefe_resuelto_en' => now()])->save();
        Bitacora::registrar('accion', 'Aprobó '.mb_strtolower(SolicitudVacaciones::TIPOS[$solicitud->tipo]).' como jefe directo', "{$solicitud->folio}, empleado {$solicitud->empleado->numero_nomina}", $e->id);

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
        Bitacora::registrar('accion', 'Rechazó '.mb_strtolower(SolicitudVacaciones::TIPOS[$solicitud->tipo]).' como jefe directo', "{$solicitud->folio}, empleado {$solicitud->empleado->numero_nomina}. Motivo: {$datos['motivo']}", $e->id);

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
