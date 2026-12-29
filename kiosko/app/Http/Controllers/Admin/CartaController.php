<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\SolicitudCarta;
use App\Support\Cartas;
use App\Support\Turnos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
            'dirigida' => Cartas::destino($c->tramite, $c->dirigida),
            'constancia' => Cartas::CONSTANCIAS[$c->constancia] ?? $c->constancia,
            'empleado' => ['numero' => $c->empleado->numero_nomina, 'nombre' => $c->empleado->nombre, 'puesto' => $c->empleado->puesto, 'seccion' => $c->empleado->seccion],
            'pedida' => $c->created_at?->toIso8601String(),
            'impresa' => $c->impresa_en?->toIso8601String(),
            'impresa_por' => $c->impresor?->name,
        ])->values()]);
    }

    /** RH corrige a quién va dirigida antes de imprimir; vacío la regresa a la de su trámite */
    public function dirigir(Request $request, SolicitudCarta $carta): JsonResponse
    {
        $datos = $request->validate(['dirigida' => ['nullable', 'string', 'max:120']], ['dirigida.*' => 'El nombre puede tener hasta 120 letras.']);
        if ($carta->estado !== SolicitudCarta::POR_IMPRIMIR) {
            return response()->json(['message' => 'Esta carta ya se imprimió.'], 409);
        }
        $carta->forceFill(['dirigida' => trim(preg_replace('/\s+/u', ' ', (string) ($datos['dirigida'] ?? ''))) ?: null])->save();
        Bitacora::registrar('accion', 'Cambió a quién va dirigida una carta', $carta->folio, $carta->empleado_id, $request->user()->id);

        return response()->json(['ok' => true, 'dirigida' => Cartas::destino($carta->tramite, $carta->dirigida)]);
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

        return view('cartas-imprimir', [
            'hoy' => Cartas::fecha(now()),
            'empresa' => config('kiosko.cartas.empresa'),
            'firma' => config('kiosko.cartas.firma'),
            'remitente' => Cartas::remitente(),
            // el membrete del cliente viene en el repo; sin él, la carta sale con el nombre de la empresa en texto
            'membrete' => is_file(public_path('assets/membrete/logo.svg')) && is_file(public_path('assets/membrete/pie.svg')),
            'cartas' => $cartas->map(fn (SolicitudCarta $c) => [
                'folio' => $c->folio,
                'constancia' => $c->constancia,
                'dirigida' => Cartas::destino($c->tramite, $c->dirigida),
                'datos' => Cartas::datos($c->empleado),
                'turno' => Turnos::de($c->empleado->turno),
            ]),
        ]);
    }
}
