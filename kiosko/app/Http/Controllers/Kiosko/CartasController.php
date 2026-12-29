<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\SolicitudCarta;
use App\Support\Cartas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Cartas en el kiosco: el empleado elige el trámite y la petición entra a la lista de RH,
 * que las imprime por tandas. Se recogen en la oficina de RH.
 */
class CartasController extends Controller
{
    /** Las del empleado de los últimos días, para que sepa si ya están listas */
    public function index(Request $request): JsonResponse
    {
        $e = $request->user('kiosko');
        $mias = SolicitudCarta::where('empleado_id', $e->id)
            ->where(fn ($q) => $q->where('estado', SolicitudCarta::POR_IMPRIMIR)->orWhere('created_at', '>=', now()->subDays(15)))
            ->latest('id')->limit(10)->get();

        return response()->json(['cartas' => $mias->map->paraEmpleado()->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate(
            ['tramite' => ['required', 'string', Rule::in(array_keys(Cartas::TRAMITES))], 'dirigida' => ['nullable', 'string', 'max:120']],
            ['tramite.*' => 'Selecciona el trámite de tu carta.', 'dirigida.*' => 'El nombre es demasiado largo.'],
        );
        $dirigida = in_array($datos['tramite'], Cartas::ESCRIBE_DESTINO, true) ? trim(preg_replace('/\s+/u', ' ', (string) ($datos['dirigida'] ?? ''))) : '';
        $e = $request->user('kiosko');

        // la misma carta que sigue en la lista de RH no se vuelve a pedir
        $pendiente = SolicitudCarta::where('empleado_id', $e->id)->where('tramite', $datos['tramite'])
            ->where('estado', SolicitudCarta::POR_IMPRIMIR)->first();
        if ($pendiente) {
            return response()->json(['message' => 'Ya pediste esta carta y RH aún no la imprime (folio '.$pendiente->folio.'). Recógela en la oficina de RH.'], 422);
        }

        $c = DB::transaction(function () use ($e, $datos, $dirigida) {
            $c = SolicitudCarta::create([
                'empleado_id' => $e->id,
                'tramite' => $datos['tramite'],
                'constancia' => Cartas::constancia($datos['tramite']),
                'estado' => SolicitudCarta::POR_IMPRIMIR,
                'dirigida' => $dirigida ?: null,
            ]);
            $c->forceFill(['folio' => 'CAR-'.str_pad((string) $c->id, 5, '0', STR_PAD_LEFT)])->save();

            return $c;
        });
        Bitacora::registrar('accion', 'Pidió una carta', "{$c->folio}: ".Cartas::nombre($c->tramite), $e->id);

        return response()->json($c->paraEmpleado(), 201);
    }
}
