<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\AccesoKiosco;
use App\Models\Bitacora;
use App\Models\Empleado;
use App\Models\EvaluacionDesempeno;
use App\Models\LicenciaMaternidad;
use App\Models\PermisoEspecial;
use App\Models\PermisoHoras;
use App\Models\PersonalCaseta;
use App\Models\Reporte;
use App\Models\ReporteGafete;
use App\Models\SolicitudVacaciones;
use App\Services\Equipos;
use App\Services\Evaluaciones;
use App\Support\Turnos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Acceso de los operadores al kiosco: número de nómina + número de seguro social (NSS).
 *
 * 1. identificar: teclea su número de nómina y se le saluda por su nombre.
 * 2. entrar: número + NSS completo (11 dígitos), comparado con el que trae la plantilla.
 * Decisión del cliente (dic 2026): por ahora no hay PIN, aunque el NSS no es secreto.
 * Compensan el bloqueo tras varios intentos fallidos, la sesión corta y la bitácora.
 */
class SesionController extends Controller
{
    public function identificar(Request $request): JsonResponse
    {
        $request->validate(['numero' => ['required', 'string', 'regex:/^\d{1,12}$/']], ['numero.*' => 'Ingresa tu número de empleado.']);

        [$empleado, $error] = $this->buscar($request->input('numero'));
        if ($error) {
            return $error;
        }

        return response()->json([
            'paso' => 'nss',
            'nombre' => $this->nombreDePila($empleado->nombre),
        ]);
    }

    public function entrar(Request $request): JsonResponse
    {
        $request->validate([
            'numero' => ['required', 'string', 'regex:/^\d{1,12}$/'],
            'nss' => ['required', 'string', 'regex:/^\d{11}$/'],
        ], ['nss.*' => 'El número de seguro social tiene 11 dígitos.']);

        [$empleado, $error] = $this->buscar($request->input('numero'));
        if ($error) {
            return $error;
        }
        $acceso = $empleado->acceso ?? new AccesoKiosco(['empleado_id' => $empleado->id, 'intentos_fallidos' => 0]);
        if (! $empleado->nssCoincide($request->input('nss'))) {
            $quedan = $acceso->registrarFallo();
            Bitacora::registrar('alerta', 'NSS incorrecto en el kiosco', $quedan === 0 ? 'Acceso bloqueado' : null, $empleado->id);

            return $this->fallo($quedan, 'El número de seguro social no coincide con el registrado en RH.');
        }

        return $this->iniciarSesion($request, $empleado, $acceso);
    }

    public function salir(Request $request): JsonResponse
    {
        $id = Auth::guard('kiosko')->id();
        if ($id) {
            Bitacora::registrar('acceso', $request->boolean('inactividad') ? 'Sesión cerrada por inactividad' : 'Cerró sesión en el kiosco', null, $id);
        }
        Auth::guard('kiosko')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true, 'csrf' => csrf_token()]);
    }

    /** Datos de quien tiene la sesión abierta, para el encabezado y "Mis datos". Sin datos sensibles completos. */
    /** Gente del jefe a la que todavía no le envía su evaluación del año (null si no tiene gente a evaluar) */
    private function porEvaluar(Empleado $jefe): ?int
    {
        $equipo = app(Evaluaciones::class)->equipoDe($jefe);
        if ($equipo->isEmpty()) {
            return null;
        }
        $enviadas = EvaluacionDesempeno::where('anio', Evaluaciones::anio())->whereIn('empleado_id', $equipo->pluck('id'))
            ->whereIn('estado', EvaluacionDesempeno::VISIBLES)->count();

        return $equipo->count() - $enviadas;
    }

    /**
     * Estado de la evaluación propia del año: el de la evaluación si el jefe ya la envió, "pendiente" si le toca
     * y su jefe todavía no la envía (un borrador del jefe también cuenta como pendiente), null si no le toca.
     */
    private function miEvaluacion(Empleado $e): ?string
    {
        $estado = EvaluacionDesempeno::where('empleado_id', $e->id)->where('anio', Evaluaciones::anio())
            ->whereIn('estado', EvaluacionDesempeno::VISIBLES)->value('estado');
        if ($estado) {
            return $estado;
        }

        return Evaluaciones::seEvalua($e) && app(Evaluaciones::class)->jefeDe($e) ? 'pendiente' : null;
    }

    public function yo(Request $request): JsonResponse
    {
        /** @var Empleado $e */
        $e = $request->user('kiosko');
        $ingreso = $e->fecha_ingreso;

        return response()->json([
            'numero' => $e->numero_nomina,
            'nombre' => $e->nombre,
            'nombre_corto' => $this->nombreDePila($e->nombre),
            'puesto' => $e->puesto,
            'categoria' => $e->categoria,
            'seccion' => $e->seccion,
            'turno' => $e->turno,
            'horario' => Turnos::de($e->turno)['horario'],
            'supervisor' => $e->nombre_supervisor,
            'ingreso' => $ingreso?->format('Y-m-d'),
            'antiguedad' => $ingreso ? $this->antiguedad($ingreso) : null,
            'nss' => $e->nssEnmascarado(),
            // quien tiene gente a cargo ve "Solicitudes de mi equipo"
            'a_cargo' => app(Equipos::class)->aCargoDe($e),
            'por_autorizar' => SolicitudVacaciones::where('jefe_empleado_id', $e->id)->where('estado', SolicitudVacaciones::CON_JEFE)->count()
                + PermisoHoras::where('jefe_empleado_id', $e->id)->where('estado', PermisoHoras::CON_JEFE)->count()
                + PermisoEspecial::where('jefe_empleado_id', $e->id)->where('estado', PermisoEspecial::CON_JEFE)->count(),
            // evaluación de desempeño: la propia y, para jefes, cuántas le faltan
            'evaluacion' => $this->miEvaluacion($e),
            'por_evaluar' => $this->porEvaluar($e),
            // documentos que no ha llevado a RH (cambios de datos y actas de permisos especiales): aviso al entrar
            'documentos_pendientes' => [...DatosController::documentosPorEntregar($e), ...PermisoEspecial::documentosPorEntregar($e), ...LicenciaMaternidad::documentosPorEntregar($e)],
            // Te escuchamos: insignia del cuadro (RH le respondió, o cuántos siguen en revisión)
            'reportes_abiertos' => Reporte::where('empleado_id', $e->id)->where('estado', '!=', Reporte::CERRADO)->count(),
            'reportes_sin_leer' => Reporte::where('empleado_id', $e->id)->where('sin_leer', true)->count(),
            // perfil caseta: ve, solo para consultar, los gafetes perdidos
            'caseta' => $caseta = PersonalCaseta::es($e),
            // caseta: cuántos ya se pagaron y falta avisar que están listos (insignia del cuadro)
            'caseta_por_avisar' => $caseta ? ReporteGafete::where('estado', ReporteGafete::PAGADO)->count() : null,
            // su gafete o tarjeta de acceso nuevos ya están en caseta: aviso en cada inicio de sesión hasta que lo recoja
            'gafetes_listos' => ReporteGafete::listosDe($e),
            'sesion_segundos' => config('kiosko.sesion_minutos') * 60,
        ]);
    }

    /** Lo llama el kiosco mientras la persona sigue tocando la pantalla, para no cerrar su sesión. */
    public function sigo(): JsonResponse
    {
        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------

    /** @return array{0: ?Empleado, 1: ?JsonResponse} */
    private function buscar(string $numero): array
    {
        $digitos = config('importacion.digitos_numero_nomina');
        $numero = $digitos > 0 ? str_pad(ltrim($numero, '0') ?: '0', $digitos, '0', STR_PAD_LEFT) : $numero;
        $empleado = Empleado::with('acceso')->where('numero_nomina', $numero)->first();

        if (! $empleado) {
            return [null, response()->json(['message' => 'No encontramos ese número. Revisa tu gafete.'], 404)];
        }
        if ($empleado->no_vino_en_carga_id !== null) {
            return [null, response()->json(['message' => 'Tu acceso está en revisión. Acude a RH.'], 403)];
        }
        if ($empleado->nss === null) {
            return [null, response()->json(['message' => 'No tenemos registrado tu número de seguro social. Acude a RH.'], 403)];
        }
        if ($empleado->acceso?->bloqueado()) {
            $min = max(1, (int) ceil(now()->diffInSeconds($empleado->acceso->bloqueado_hasta) / 60));

            return [null, response()->json(['message' => "Acceso bloqueado por intentos fallidos. Intenta en {$min} ".($min === 1 ? 'minuto' : 'minutos').' o acude a RH.'], 423)];
        }

        return [$empleado, null];
    }

    private function iniciarSesion(Request $request, Empleado $empleado, AccesoKiosco $acceso): JsonResponse
    {
        $acceso->registrarExito();
        Auth::guard('kiosko')->login($empleado);
        $request->session()->regenerate();
        $request->session()->put('kiosko_actividad', now()->timestamp);
        Bitacora::registrar('acceso', 'Entró al kiosco', null, $empleado->id);

        return response()->json(['ok' => true, 'csrf' => csrf_token()]);
    }

    private function fallo(int $quedan, string $mensaje): JsonResponse
    {
        if ($quedan === 0) {
            $min = config('kiosko.bloqueo_minutos');

            return response()->json(['message' => "Demasiados intentos. Tu acceso se bloqueó {$min} minutos. Si tu número de seguro social no coincide, acude a RH."], 423);
        }

        return response()->json(['message' => "{$mensaje} Te ".($quedan === 1 ? 'queda 1 intento.' : "quedan {$quedan} intentos.")], 422);
    }

    private function nombreDePila(string $nombre): string
    {
        return explode(' ', trim($nombre))[0];
    }

    private function antiguedad(Carbon $ingreso): string
    {
        $d = $ingreso->diff(now());
        $partes = [];
        if ($d->y) {
            $partes[] = $d->y.' '.($d->y === 1 ? 'año' : 'años');
        }
        if ($d->m) {
            $partes[] = $d->m.' '.($d->m === 1 ? 'mes' : 'meses');
        }

        return $partes ? implode(' y ', $partes) : 'Menos de un mes';
    }
}
