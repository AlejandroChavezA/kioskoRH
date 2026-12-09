<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Empleado;
use App\Models\EvaluacionDesempeno;
use App\Services\Evaluaciones;
use App\Services\EvaluacionWord;
use App\Support\Evaluacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Evaluaciones de desempeño para RH: el avance por jefe y las confirmadas por el empleado,
 * que se imprimen ya llenas para firmar (el formato se arma al momento, no se guarda).
 */
class EvaluacionController extends Controller
{
    public function index(): JsonResponse
    {
        $anio = Evaluaciones::anio();
        // a quién le toca: activos no administrativos con jefe en la plantilla
        $todos = Empleado::query()->whereNull('no_vino_en_carga_id')->get(['id', 'numero_nomina', 'nombre', 'puesto', 'turno', 'clave_supervisor', 'no_vino_en_carga_id']);
        $porNumero = $todos->keyBy('numero_nomina');
        $tocan = $todos->filter(fn (Empleado $e) => Evaluaciones::seEvalua($e));
        $evs = EvaluacionDesempeno::with(['empleado:id,numero_nomina,nombre,puesto', 'evaluador:id,nombre', 'impresor:id,name'])->where('anio', $anio)->get();
        $estadoDe = $evs->pluck('estado', 'empleado_id');

        $porJefe = $tocan->filter(fn ($e) => $e->clave_supervisor && isset($porNumero[$e->clave_supervisor]))
            ->groupBy('clave_supervisor')->map(function ($gente, $clave) use ($porNumero, $estadoDe) {
                $estados = $gente->map(fn ($e) => $estadoDe[$e->id] ?? 'sin_iniciar');

                return [
                    'jefe' => $porNumero[$clave]->nombre,
                    'numero' => $clave,
                    'total' => $gente->count(),
                    'pendientes' => $estados->filter(fn ($s) => in_array($s, ['sin_iniciar', EvaluacionDesempeno::BORRADOR], true))->count(),
                    'enviadas' => $estados->filter(fn ($s) => in_array($s, EvaluacionDesempeno::VISIBLES, true))->count(),
                ];
            })->sortByDesc('pendientes')->values();

        $cuenta = fn (array $estados) => $tocan->filter(fn ($e) => in_array($estadoDe[$e->id] ?? 'sin_iniciar', $estados, true))->count();

        return response()->json([
            'anio' => $anio,
            'word' => EvaluacionWord::disponible(),
            'resumen' => [
                'tocan' => $tocan->count(),
                'pendientes' => $cuenta(['sin_iniciar', EvaluacionDesempeno::BORRADOR]),
                'por_confirmar' => $cuenta([EvaluacionDesempeno::ENVIADA]),
                'por_imprimir' => $cuenta([EvaluacionDesempeno::CONFIRMADA]),
                'impresas' => $cuenta([EvaluacionDesempeno::IMPRESA]),
                'sin_jefe' => $tocan->filter(fn ($e) => ! $e->clave_supervisor || ! isset($porNumero[$e->clave_supervisor]))->count(),
            ],
            'por_jefe' => $porJefe,
            'evaluaciones' => $evs->whereIn('estado', EvaluacionDesempeno::VISIBLES)->sortBy('id')->map(fn (EvaluacionDesempeno $ev) => [
                'id' => $ev->id,
                'folio' => $ev->folio,
                'estado' => $ev->estado,
                'empleado' => ['numero' => $ev->empleado?->numero_nomina, 'nombre' => $ev->empleado?->nombre, 'puesto' => $ev->empleado?->puesto],
                'evaluador' => $ev->evaluador?->nombre,
                'promedio_final' => $ev->promedio_final,
                'enviada' => $ev->enviada_en?->toIso8601String(),
                'confirmada' => $ev->confirmada_en?->toIso8601String(),
                'impresa' => $ev->impresa_en?->toIso8601String(),
                'impresa_por' => $ev->impresor?->name,
            ])->values(),
        ]);
    }

    /** RH confirma que salieron bien de la impresora */
    public function impresas(Request $request): JsonResponse
    {
        $datos = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);
        $evs = EvaluacionDesempeno::whereIn('id', $datos['ids'])->where('estado', EvaluacionDesempeno::CONFIRMADA)->get();
        foreach ($evs as $ev) {
            $ev->forceFill(['estado' => EvaluacionDesempeno::IMPRESA, 'impresa_en' => now(), 'impresa_por' => $request->user()->id])->save();
        }
        if ($evs->isNotEmpty()) {
            Bitacora::registrar('accion', 'Imprimió evaluaciones de desempeño', $evs->count().': '.$evs->pluck('folio')->implode(', '), null, $request->user()->id);
        }

        return response()->json(['impresas' => $evs->count()]);
    }

    /** El Word del cliente ya lleno: uno solo se baja como .docx, varios en un .zip. Se arma al momento y no se guarda. */
    public function word(Request $request, EvaluacionWord $word): BinaryFileResponse
    {
        abort_unless(EvaluacionWord::disponible(), 404, 'Falta la plantilla de Word de la evaluación.');
        $evs = $this->pedidas($request);
        Bitacora::registrar('accion', 'Descargó evaluaciones en Word', $evs->pluck('folio')->implode(', '), null, $request->user()->id);

        return $evs->count() === 1
            ? response()->download($word->generar($evs->first()), EvaluacionWord::nombreArchivo($evs->first()))->deleteFileAfterSend()
            : response()->download($word->generarVarias($evs), 'Evaluaciones '.Evaluaciones::anio().' ('.$evs->count().').zip')->deleteFileAfterSend();
    }

    /** Ventana de impresión: el formato del cliente ya lleno, una evaluación tras otra */
    public function imprimir(Request $request): View
    {
        $evs = $this->pedidas($request);
        Bitacora::registrar('accion', 'Abrió evaluaciones para imprimir', $evs->pluck('folio')->implode(', '), null, $request->user()->id);

        return view('evaluacion-imprimir', [
            'evaluaciones' => $evs,
            'conductas' => Evaluacion::CONDUCTAS,
            'escala' => Evaluacion::ESCALA_METAS,
            'fecha' => fn (?Carbon $d) => $d?->locale('es')->translatedFormat('j \d\e F \d\e Y'),
        ]);
    }

    /** Las de ?ids=1,2,3 que ya envió el jefe */
    private function pedidas(Request $request): Collection
    {
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->query('ids')))), 0, 500);
        abort_if(! $ids, 404);
        $evs = EvaluacionDesempeno::with(['empleado', 'evaluador'])->whereIn('id', $ids)->whereIn('estado', EvaluacionDesempeno::VISIBLES)->orderBy('id')->get();
        abort_if($evs->isEmpty(), 404);

        return $evs;
    }
}
