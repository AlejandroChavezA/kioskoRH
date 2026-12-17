<?php

namespace App\Http\Controllers\Kiosko;

use App\Http\Controllers\Controller;
use App\Services\Prenomina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Prenómina en el kiosco: solo los días de quien entró, de la semana más reciente o de la que elija. */
class PrenominaController extends Controller
{
    public function index(Request $request, Prenomina $prenomina): JsonResponse
    {
        $datos = $request->validate(['semana' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json($prenomina->de($request->user('kiosko'), $datos['semana'] ?? null));
    }
}
