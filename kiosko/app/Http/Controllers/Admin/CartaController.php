<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\SolicitudCarta;
use App\Support\Cartas;
use App\Support\Turnos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Cartas por imprimir. Las peticiones del kiosco se juntan en una lista y RH las imprime de una vez:
 * la ventana de impresión arma cada carta al momento (no se guarda ningún archivo) y, cuando RH
 * confirma que salieron bien, se marcan como impresas y el empleado las ve "listas para recoger".
 */
class CartaController extends Controller
{
    public function index(): JsonResponse
    {
        $cartas = SolicitudCarta::with(['empleado', 'impresor'])
            ->where(fn ($q) => $q->where('estado', SolicitudCarta::POR_IMPRIMIR)->orWhere('impresa_en', '>=', now()->subDays(7)))
            ->orderBy('id')->limit(500)->get();

        return response()->json(['cartas' => $cartas->map(fn (SolicitudCarta $c) => [
            'id' => $c->id,
            'folio' => $c->folio,
            'estado' => $c->estado,
            'carta' => Cartas::nombre($c->tramite),
            'constancia' => Cartas::CONSTANCIAS[$c->constancia] ?? $c->constancia,
            'empleado' => ['numero' => $c->empleado->numero_nomina, 'nombre' => $c->empleado->nombre, 'puesto' => $c->empleado->puesto, 'seccion' => $c->empleado->seccion],
            'pedida' => $c->created_at?->toIso8601String(),
            'impresa' => $c->impresa_en?->toIso8601String(),
            'impresa_por' => $c->impresor?->name,
        ])->values()]);
    }

    /** RH confirma que las cartas salieron bien de la impresora */
    public function impresas(Request $request): JsonResponse
    {
        $datos = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);
        $cartas = SolicitudCarta::whereIn('id', $datos['ids'])->where('estado', SolicitudCarta::POR_IMPRIMIR)->get();
        foreach ($cartas as $c) {
            $c->forceFill(['estado' => SolicitudCarta::IMPRESA, 'impresa_en' => now(), 'impresa_por' => $request->user()->id])->save();
        }
        if ($cartas->isNotEmpty()) {
            Bitacora::registrar('accion', 'Imprimió cartas', $cartas->count().' cartas: '.$cartas->pluck('folio')->implode(', '), null, $request->user()->id);
        }

        return response()->json(['impresas' => $cartas->count()]);
    }

    /** Ventana de impresión: una carta por hoja, armada con los datos de la plantilla en este momento */
    public function imprimir(Request $request): View
    {
        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids'))));
        abort_if(! $ids, 404);
        $cartas = SolicitudCarta::with('empleado')->whereIn('id', $ids)->orderBy('id')->get();
        abort_if($cartas->isEmpty(), 404);

        Bitacora::registrar('accion', 'Abrió cartas para imprimir', $cartas->pluck('folio')->implode(', '), null, $request->user()->id);

        $fecha = fn (?Carbon $d) => $d?->locale('es')->translatedFormat('j \d\e F \d\e Y');

        return view('cartas-imprimir', [
            'hoy' => $fecha(now()),
            'empresa' => config('kiosko.cartas.empresa'),
            'firma' => config('kiosko.cartas.firma'),
            'cartas' => $cartas->map(fn (SolicitudCarta $c) => [
                'folio' => $c->folio,
                'constancia' => $c->constancia,
                'titulo' => Cartas::CONSTANCIAS[$c->constancia] ?? 'Constancia',
                'para' => Cartas::para($c->tramite),
                'e' => $c->empleado,
                'ingreso' => $fecha($c->empleado->fecha_ingreso),
                'turno' => Turnos::de($c->empleado->turno),
            ]),
        ]);
    }
}
