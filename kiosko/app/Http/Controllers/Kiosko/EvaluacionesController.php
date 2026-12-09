<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Empleado;
use App\Models\EvaluacionDesempeno;
use App\Services\Evaluaciones;
use App\Support\Evaluacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Evaluación de desempeño en el kiosco (también la abren los coordinadores desde su computadora).
 * El jefe evalúa a su gente y la envía; el empleado la lee y confirma; RH la imprime para firmar.
 */
class EvaluacionesController extends Controller
{
    public function __construct(private Evaluaciones $evaluaciones) {}

    /** El jefe: su gente a evaluar este año y en qué va cada una */
    public function equipo(Request $request): JsonResponse
    {
        $jefe = $request->user('kiosko');
        $anio = Evaluaciones::anio();
        $equipo = $this->evaluaciones->equipoDe($jefe);
        $evs = EvaluacionDesempeno::where('anio', $anio)->whereIn('empleado_id', $equipo->pluck('id'))->get()->keyBy('empleado_id');

        return response()->json([
            'anio' => $anio,
            'formato' => Evaluacion::formato(),
            'personas' => $equipo->map(fn (Empleado $e) => [
                'id' => $e->id,
                'nombre' => $e->nombre,
                'puesto' => $e->puesto,
                'estado' => $evs[$e->id]->estado ?? 'sin_iniciar',
                'folio' => $evs[$e->id]->folio ?? null,
                'promedio_final' => $evs[$e->id]->promedio_final ?? null,
            ])->values(),
        ]);
    }

    /** El jefe abre la evaluación de una persona de su equipo (vacía si no la ha empezado) */
    public function ver(Request $request, Empleado $empleado): JsonResponse
    {
        $this->revisarEquipo($request, $empleado);
        $ev = $this->buscar($empleado) ?? new EvaluacionDesempeno($this->evaluaciones->limpiar([]) + ['estado' => EvaluacionDesempeno::BORRADOR]);

        return response()->json([
            'anio' => Evaluaciones::anio(),
            'persona' => ['id' => $empleado->id, 'nombre' => $empleado->nombre, 'puesto' => $empleado->puesto, 'numero' => $empleado->numero_nomina],
            'evaluacion' => $ev->respuestas() + ['faltantes' => $this->evaluaciones->faltantes($ev)],
        ]);
    }

    /** Guarda lo que lleva (borrador). Se llama sola mientras el jefe la llena. */
    public function guardar(Request $request, Empleado $empleado): JsonResponse
    {
        $this->revisarEquipo($request, $empleado);
        $ev = $this->guardarBorrador($request, $empleado);
        if ($ev === null) {
            return response()->json(['message' => 'Esta evaluación ya se envió y no se puede cambiar.'], 422);
        }

        return response()->json(['evaluacion' => $ev->respuestas() + ['faltantes' => $this->evaluaciones->faltantes($ev)]]);
    }

    /** El jefe la termina: queda lista para que el empleado la lea y la confirme */
    public function enviar(Request $request, Empleado $empleado): JsonResponse
    {
        $this->revisarEquipo($request, $empleado);
        $ev = $this->guardarBorrador($request, $empleado);
        if ($ev === null) {
            return response()->json(['message' => 'Esta evaluación ya se envió.'], 422);
        }
        if ($falta = $this->evaluaciones->faltantes($ev)) {
            return response()->json(['message' => 'Falta: '.implode('; ', $falta).'.', 'faltantes' => $falta], 422);
        }
        $ev->forceFill(['estado' => EvaluacionDesempeno::ENVIADA, 'enviada_en' => now(), 'folio' => $ev->folio ?? 'EVA-'.str_pad((string) $ev->id, 5, '0', STR_PAD_LEFT)])->save();
        Bitacora::registrar('accion', 'Envió evaluación de desempeño', "{$ev->folio}, de {$empleado->nombre}", $request->user('kiosko')->id);

        return response()->json(['evaluacion' => $ev->respuestas()]);
    }

    /** El empleado: su evaluación del año, solo si su jefe ya la envió */
    public function mia(Request $request): JsonResponse
    {
        $e = $request->user('kiosko');
        $ev = EvaluacionDesempeno::with('evaluador:id,nombre')->where('empleado_id', $e->id)->where('anio', Evaluaciones::anio())
            ->whereIn('estado', EvaluacionDesempeno::VISIBLES)->first();

        return response()->json([
            'anio' => Evaluaciones::anio(),
            'formato' => Evaluacion::formato(),
            'evaluacion' => $ev?->respuestas(),
            // mientras no llega: quién la va a llenar, para que sepa con quién preguntar (solo el nombre)
            'jefe' => $ev ? null : (Evaluaciones::seEvalua($e) ? $this->evaluaciones->jefeDe($e)?->nombre : null),
        ]);
    }

    /** El empleado confirma que la leyó; después RH la imprime para que la firme */
    public function confirmar(Request $request): JsonResponse
    {
        $e = $request->user('kiosko');
        $ev = EvaluacionDesempeno::where('empleado_id', $e->id)->where('anio', Evaluaciones::anio())->where('estado', EvaluacionDesempeno::ENVIADA)->first();
        if (! $ev) {
            return response()->json(['message' => 'No tienes una evaluación por confirmar.'], 422);
        }
        $ev->forceFill(['estado' => EvaluacionDesempeno::CONFIRMADA, 'confirmada_en' => now()])->save();
        Bitacora::registrar('accion', 'Confirmó su evaluación de desempeño', $ev->folio, $e->id);

        return response()->json(['evaluacion' => $ev->load('evaluador:id,nombre')->respuestas()]);
    }

    private function revisarEquipo(Request $request, Empleado $empleado): void
    {
        abort_unless($this->evaluaciones->esDeSuEquipo($request->user('kiosko'), $empleado), 403, 'Esta persona no está en tu equipo.');
    }

    private function buscar(Empleado $empleado): ?EvaluacionDesempeno
    {
        return EvaluacionDesempeno::with('evaluador:id,nombre')->where('empleado_id', $empleado->id)->where('anio', Evaluaciones::anio())->first();
    }

    /** null si ya no es borrador */
    private function guardarBorrador(Request $request, Empleado $empleado): ?EvaluacionDesempeno
    {
        $datos = $request->validate([
            'metas' => ['nullable', 'array', 'max:'.config('kiosko.evaluacion.metas_max', 5)],
            'metas.*.nombre' => ['nullable', 'string', 'max:80'],
            'metas.*.calif' => ['nullable', 'integer', 'between:1,5'],
            'metas.*.comentario' => ['nullable', 'string', 'max:600'],
            'conductas' => ['nullable', 'array'],
            'conductas.*.calif' => ['nullable', 'integer', 'between:1,5'],
            'conductas.*.comentario' => ['nullable', 'string', 'max:600'],
            'desarrollo' => ['nullable', 'string', 'max:1500'],
            'comentario_final' => ['nullable', 'string', 'max:1000'],
        ], ['*.max' => 'El texto es demasiado largo.', 'max' => 'El texto es demasiado largo.']);

        return DB::transaction(function () use ($request, $empleado, $datos) {
            $ev = EvaluacionDesempeno::where('empleado_id', $empleado->id)->where('anio', Evaluaciones::anio())->lockForUpdate()->first()
                ?? new EvaluacionDesempeno(['empleado_id' => $empleado->id, 'anio' => Evaluaciones::anio(), 'estado' => EvaluacionDesempeno::BORRADOR]);
            if ($ev->estado !== EvaluacionDesempeno::BORRADOR) {
                return null;
            }
            $ev->fill($this->evaluaciones->limpiar($datos) + ['evaluador_id' => $request->user('kiosko')->id]);
            $this->evaluaciones->calcularPromedios($ev);
            $ev->save();

            return $ev->load('evaluador:id,nombre');
        });
    }
}
