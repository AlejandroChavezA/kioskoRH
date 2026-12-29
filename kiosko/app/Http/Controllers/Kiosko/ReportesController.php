<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Reporte;
use App\Support\Reportes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** "Te escuchamos": Pago, Transporte, Comedor, Checadas y Quejas y sugerencias. RH contesta en el panel, en Reportes. */
class ReportesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $mios = Reporte::with('respuestas.user')->where('empleado_id', $request->user('kiosko')->id)->vigentes(30)->latest('id')->limit(30)->get();

        return response()->json(['reportes' => $mios->map->datos()->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $tema = (string) $request->input('tema');
        $motivo = (string) $request->input('motivo');
        $request->merge(['comentario' => trim((string) $request->input('comentario')) ?: null]);
        $datos = $request->validate([
            'tema' => ['required', Rule::in(array_keys(Reportes::TEMAS))],
            'motivo' => ['required', Rule::in(Reportes::TEMAS[$tema][1] ?? [])],
            'cuando' => [Rule::requiredIf(in_array($tema, Reportes::CON_CUANDO, true)), 'nullable', Rule::in(Reportes::CUANDO)],
            'ruta' => [Rule::requiredIf(in_array($motivo, Reportes::CON_RUTA, true)), 'nullable', Rule::in(Reportes::RUTAS)],
            'comentario' => [Rule::requiredIf($tema === 'quejas'), 'nullable', 'string', 'max:500'],
        ], [
            'tema.*' => 'Selecciona el tema.', 'motivo.*' => 'Selecciona el motivo.', 'cuando.*' => 'Selecciona cuándo ocurrió.',
            'ruta.*' => 'Selecciona tu ruta.', 'comentario.required' => 'Cuéntanos qué pasó.', 'comentario.*' => 'El texto es demasiado largo.',
        ]);
        $e = $request->user('kiosko');

        $r = DB::transaction(function () use ($e, $datos, $tema, $motivo) {
            $r = Reporte::create([
                'empleado_id' => $e->id, 'tema' => $tema, 'motivo' => $motivo, 'estado' => Reporte::NUEVO, 'comentario' => $datos['comentario'] ?? null,
                'cuando' => in_array($tema, Reportes::CON_CUANDO, true) ? $datos['cuando'] : null,
                'ruta' => in_array($motivo, Reportes::CON_RUTA, true) ? $datos['ruta'] : null,
            ]);
            $r->forceFill(['folio' => 'TKT-'.str_pad((string) $r->id, 5, '0', STR_PAD_LEFT)])->save();

            return $r;
        });
        // sin el texto: la bitácora la ve más gente que Reportes
        Bitacora::registrar('accion', 'Envió un reporte a RH', "{$r->folio}: ".Reportes::TEMAS[$tema][0], $e->id);

        return response()->json($r->load('respuestas')->datos(), 201);
    }

    /** Abrió el reporte y leyó lo que RH le contestó */
    public function leido(Request $request, Reporte $reporte): JsonResponse
    {
        abort_if($reporte->empleado_id !== $request->user('kiosko')->id, 404);
        if ($reporte->sin_leer) {
            $reporte->forceFill(['sin_leer' => false])->save();
        }

        return response()->json(['ok' => true]);
    }
}
