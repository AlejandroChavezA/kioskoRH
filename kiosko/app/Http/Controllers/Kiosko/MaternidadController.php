<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\LicenciaMaternidad;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Licencia de maternidad en el kiosco: la empleada pone la fecha probable de parto y el aviso llega directo a RH.
 * El jefe no la aprueba ni la ve en el kiosco: es información médica.
 */
class MaternidadController extends Controller
{
    /** un embarazo dura unas 40 semanas; hasta aquí llega el calendario */
    private const DIAS_MAX = 290;

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'abierta' => LicenciaMaternidad::abiertaDe($request->user('kiosko'))?->datos(),
            'desde' => today()->format('Y-m-d'),
            'hasta' => today()->addDays(self::DIAS_MAX)->format('Y-m-d'),
            'dias_antes' => config('kiosko.maternidad.dias_antes'),
            'dias_despues' => config('kiosko.maternidad.dias_despues'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(
            ['fecha_parto' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(self::DIAS_MAX)->format('Y-m-d')]],
            ['fecha_parto.*' => 'Elige en el calendario tu fecha probable de parto.'],
        );
        $e = $request->user('kiosko');
        if ($ya = LicenciaMaternidad::abiertaDe($e)) {
            return response()->json(['message' => "Ya tienes una licencia de maternidad (folio {$ya->folio})."], 422);
        }
        $parto = CarbonImmutable::parse($request->input('fecha_parto'));
        $m = DB::transaction(function () use ($e, $parto) {
            $m = LicenciaMaternidad::create(['empleado_id' => $e->id, 'fecha_parto' => $parto, 'estado' => LicenciaMaternidad::EN_RH] + LicenciaMaternidad::estimar($parto));
            $m->forceFill(['folio' => 'MAT-'.str_pad((string) $m->id, 5, '0', STR_PAD_LEFT)])->save();

            return $m;
        });
        Bitacora::registrar('accion', 'Avisó licencia de maternidad', $m->folio, $e->id);

        return response()->json($m->datos(), 201);
    }

    /** Mientras RH no la registra: por si se equivocó de fecha o ya no la necesita */
    public function cancelar(Request $request, LicenciaMaternidad $licencia): JsonResponse
    {
        $e = $request->user('kiosko');
        abort_if($licencia->empleado_id !== $e->id, 404);
        if ($licencia->estado !== LicenciaMaternidad::EN_RH) {
            return response()->json(['message' => 'RH ya la registró. Si hay un cambio, acude a RH.'], 409);
        }
        $licencia->forceFill(['estado' => LicenciaMaternidad::CANCELADA])->save();
        Bitacora::registrar('accion', 'Canceló su aviso de maternidad', $licencia->folio, $e->id);

        return response()->json(['ok' => true]);
    }
}
