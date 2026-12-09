<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Empleado;
use App\Models\Voto;
use App\Services\Votaciones;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Votar en el kiosco: compañero y supervisor destacado del mes, un voto por categoría */
class VotosController extends Controller
{
    public function __construct(private Votaciones $votaciones) {}

    /** El mes en curso y por quién ya votó el empleado */
    public function index(Request $request): JsonResponse
    {
        $e = $request->user('kiosko');
        $periodo = Votaciones::periodo();
        $mios = Voto::with('nominado:id,nombre')->where('empleado_id', $e->id)->where('periodo', $periodo)->get()->keyBy('categoria');

        return response()->json([
            'periodo' => $periodo,
            'mes' => Votaciones::nombreMes($periodo),
            'votos' => collect(Voto::CATEGORIAS)->map(fn ($n, $cat) => isset($mios[$cat])
                ? ['folio' => $mios[$cat]->folio, 'nombre' => $mios[$cat]->nominado?->nombre]
                : null),
        ]);
    }

    /** Resultados mientras escribe el nombre */
    public function buscar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'categoria' => ['required', Rule::in(array_keys(Voto::CATEGORIAS))],
            'q' => ['nullable', 'string', 'max:60'],
        ]);

        return response()->json(['personas' => $this->votaciones->buscar($request->user('kiosko'), $datos['categoria'], $datos['q'] ?? '')]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'categoria' => ['required', Rule::in(array_keys(Voto::CATEGORIAS))],
            'nominado_id' => ['required', 'integer'],
        ], ['categoria.*' => 'Selecciona la categoría.', 'nominado_id.*' => 'Selecciona a la persona.']);
        $e = $request->user('kiosko');
        $cat = $datos['categoria'];
        $periodo = Votaciones::periodo();

        $nominado = Empleado::where('id', $datos['nominado_id'])->whereNull('no_vino_en_carga_id')->first();
        if (! $nominado) {
            return $this->error('Esa persona no aparece en la plantilla. Búscala de nuevo.');
        }
        if ($nominado->id === $e->id) {
            return $this->error('No puedes votar por ti.');
        }
        if (! $this->votaciones->puedeRecibir($nominado, $cat)) {
            return $this->error($cat === 'supervisor'
                ? 'Esa persona no tiene gente a cargo: vota por ella como compañero destacado.'
                : 'Esa persona tiene gente a cargo: vota por ella como supervisor destacado.');
        }
        $ya = Voto::with('nominado:id,nombre')->where('empleado_id', $e->id)->where('categoria', $cat)->where('periodo', $periodo)->first();
        if ($ya) {
            return $this->error('Ya votaste este mes por '.$ya->nominado?->nombre.' como '.mb_strtolower(Voto::CATEGORIAS[$cat]).'.');
        }

        try {
            $voto = DB::transaction(function () use ($e, $nominado, $cat, $periodo) {
                $v = Voto::create(['periodo' => $periodo, 'categoria' => $cat, 'empleado_id' => $e->id, 'nominado_id' => $nominado->id]);
                $v->forceFill(['folio' => 'VOT-'.str_pad((string) $v->id, 5, '0', STR_PAD_LEFT)])->save();

                return $v;
            });
        } catch (QueryException) {
            return $this->error('Ya votaste este mes en esta categoría.');   // dos toques al mismo tiempo
        }
        // en la bitácora va que votó, no por quién
        Bitacora::registrar('accion', 'Votó', Voto::CATEGORIAS[$cat].", {$voto->folio}", $e->id);

        return response()->json(['folio' => $voto->folio, 'categoria' => $cat, 'nombre' => $nominado->nombre], 201);
    }

    private function error(string $mensaje): JsonResponse
    {
        return response()->json(['message' => $mensaje], 422);
    }
}
