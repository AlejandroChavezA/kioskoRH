<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Voto;
use App\Services\Votaciones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Resultados de la votación del mes. Solo conteos: el panel no muestra quién votó por quién. */
class VotoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate(['periodo' => ['nullable', 'date_format:Y-m']]);
        $periodo = $datos['periodo'] ?? Votaciones::periodo();

        $conteos = Voto::query()->where('periodo', $periodo)
            ->selectRaw('categoria, nominado_id, count(*) as votos, max(created_at) as ultimo')
            ->groupBy('categoria', 'nominado_id')->with('nominado:id,numero_nomina,nombre,puesto,seccion')->get();

        $periodos = Voto::query()->distinct()->pluck('periodo')->push(Votaciones::periodo())->unique()->sortDesc()->values();

        return response()->json([
            'periodo' => $periodo,
            'mes' => Votaciones::nombreMes($periodo),
            'periodos' => $periodos->map(fn ($p) => ['periodo' => $p, 'mes' => Votaciones::nombreMes($p)]),
            'votantes' => Voto::where('periodo', $periodo)->distinct()->count('empleado_id'),
            'categorias' => collect(Voto::CATEGORIAS)->map(fn ($nombre, $cat) => [
                'nombre' => $nombre,
                'total' => (int) $conteos->where('categoria', $cat)->sum('votos'),
                'personas' => $conteos->where('categoria', $cat)->sortBy([['votos', 'desc'], ['ultimo', 'asc']])->take(20)
                    ->map(fn ($c) => [
                        'numero' => $c->nominado?->numero_nomina, 'nombre' => $c->nominado?->nombre,
                        'puesto' => $c->nominado?->puesto, 'seccion' => $c->nominado?->seccion, 'votos' => (int) $c->votos,
                    ])->values(),
            ]),
        ]);
    }
}
