<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Empleado;
use App\Models\SolicitudDato;
use App\Services\Vacaciones;
use App\Support\Turnos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Datos personales en el kiosco ("Te escuchamos → Datos personales", cliente, diciembre 2026).
 * Solo se puede pedir cambiar domicilio, teléfono y número de hijos. Nada cambia hasta que RH lo valida:
 * hijos lleva acta de nacimiento y domicilio comprobante, a más tardar en 3 días hábiles de su turno;
 * si no lo lleva, el kiosco le recuerda en el Inicio que no ha llevado los documentos.
 */
class DatosController extends Controller
{
    public function __construct(private Vacaciones $vacaciones) {}

    /** Sus solicitudes (las pendientes y las resueltas de los últimos 30 días) y lo que hay hoy en la plantilla */
    public function index(Request $request): JsonResponse
    {
        $e = $request->user('kiosko');
        $mias = SolicitudDato::where('empleado_id', $e->id)
            ->where(fn ($q) => $q->where('estado', SolicitudDato::PENDIENTE)->orWhere('rh_resuelto_en', '>=', now()->subDays(30)))
            ->latest('id')->limit(20)->get();

        return response()->json([
            'solicitudes' => $mias->map->paraEmpleado()->values(),
            'actuales' => ['domicilio' => self::domicilio($e), 'telefono' => $e->telefono],
            'dias_para_documentos' => (int) config('kiosko.datos.dias_para_documentos', 3),
            // si lo pide hoy, hasta cuándo tiene para llevar el documento (para decírselo antes de enviar)
            'limite_si_pide_hoy' => $this->vacaciones->diasHabilesDespues(today(), (int) config('kiosko.datos.dias_para_documentos', 3), Turnos::de($e->turno)['dias'])->format('Y-m-d'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $dato = $request->input('dato');
        $reglas = match ($dato) {
            'domicilio' => ['required', 'string', 'min:10', 'max:300'],
            'telefono' => ['required', 'string', 'regex:/^\d{10}$/'],
            'hijos' => ['required', 'integer', 'min:0', 'max:20'],
            default => ['nullable'],
        };
        $datos = $request->validate(['dato' => ['required', Rule::in(array_keys(SolicitudDato::DATOS))], 'valor' => $reglas], [
            'dato.*' => 'Selecciona qué dato quieres cambiar.',
            'valor.required' => 'Escribe el dato nuevo.',
            'valor.min' => 'Escribe tu domicilio completo: calle, número, colonia y código postal.',
            'valor.max' => 'El domicilio es demasiado largo.',
            'valor.regex' => 'El teléfono debe tener 10 dígitos.',
            'valor.integer' => 'Selecciona cuántos hijos tienes.',
            'valor.*' => 'Revisa el dato que escribiste.',
        ]);
        $e = $request->user('kiosko');

        // uno por dato mientras RH no lo resuelva
        $pendiente = SolicitudDato::where('empleado_id', $e->id)->where('dato', $dato)->where('estado', SolicitudDato::PENDIENTE)->first();
        if ($pendiente) {
            return response()->json(['message' => 'Ya pediste cambiar este dato y RH aún no lo valida (folio '.$pendiente->folio.').'], 422);
        }

        $documento = SolicitudDato::DATOS[$dato]['documento'];
        $limite = $documento
            ? $this->vacaciones->diasHabilesDespues(today(), (int) config('kiosko.datos.dias_para_documentos', 3), Turnos::de($e->turno)['dias'])
            : null;
        $valor = $dato === 'domicilio' ? trim(preg_replace('/\s+/', ' ', (string) $datos['valor'])) : (string) $datos['valor'];

        $s = DB::transaction(function () use ($e, $dato, $valor, $documento, $limite) {
            $s = SolicitudDato::create([
                'empleado_id' => $e->id,
                'dato' => $dato,
                'valor_anterior' => match ($dato) {
                    'domicilio' => self::domicilio($e), 'telefono' => $e->telefono, default => null
                },
                'valor_nuevo' => $valor,
                'documento' => $documento,
                'limite' => $limite,
                'estado' => SolicitudDato::PENDIENTE,
            ]);
            $s->forceFill(['folio' => 'DAT-'.str_pad((string) $s->id, 5, '0', STR_PAD_LEFT)])->save();

            return $s;
        });
        Bitacora::registrar('accion', 'Pidió cambiar un dato personal', "{$s->folio}: ".SolicitudDato::DATOS[$dato]['nombre'], $e->id);

        return response()->json($s->paraEmpleado(), 201);
    }

    /**
     * Los documentos que todavía no lleva a RH: desde que pide el cambio hasta que RH lo valida o lo rechaza
     * (cliente, dic. 2026: "hasta que lo entregue, no hasta que se venza"). El kiosco lo avisa al entrar y en el Inicio.
     */
    public static function documentosPorEntregar(Empleado $e): array
    {
        return SolicitudDato::where('empleado_id', $e->id)->where('estado', SolicitudDato::PENDIENTE)
            ->whereNotNull('documento')->orderBy('limite')->get()
            ->map(fn (SolicitudDato $s) => ['folio' => $s->folio, 'dato_nombre' => SolicitudDato::DATOS[$s->dato]['nombre'], 'documento' => $s->documento, 'limite' => $s->limite?->format('Y-m-d'), 'vencida' => $s->vencida()])
            ->values()->all();
    }

    /** Domicilio de la plantilla en una línea: "Calle 123, Colonia, C.P. 12345" */
    public static function domicilio(Empleado $e): ?string
    {
        $calle = trim(($e->calle ?? '').' '.($e->numero_exterior ?? ''));
        $partes = array_filter([$calle, $e->colonia, $e->codigo_postal ? 'C.P. '.$e->codigo_postal : null]);

        return $partes ? implode(', ', $partes) : null;
    }
}
