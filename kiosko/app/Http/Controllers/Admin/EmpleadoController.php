<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Empleado;
use App\Services\Equipos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmpleadoController extends Controller
{
    /** Lista de la plantilla publicada, con búsqueda por número, nombre, puesto o sección. */
    public function index(Request $request, Equipos $equipos): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $pagina = Empleado::query()
            ->when($q !== '', function ($consulta) use ($q) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $consulta->where(fn ($w) => $w->where('numero_nomina', 'like', $like)->orWhere('nombre', 'like', $like)
                    ->orWhere('puesto', 'like', $like)->orWhere('seccion', 'like', $like));
            })
            ->orderBy('nombre')
            ->paginate(50);

        return response()->json([
            'total_plantilla' => Empleado::count(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'paginas' => $pagina->lastPage(),
            'empleados' => collect($pagina->items())->map(fn (Empleado $e) => [
                'id' => $e->id,
                'datos' => $this->datos($e),
                'a_cargo' => $equipos->aCargoDe($e),
                'no_vino' => $e->no_vino_en_carga_id !== null,
            ]),
        ]);
    }

    /**
     * Todos los campos de la plantilla de un empleado, más sus últimos cambios.
     * El RFC y el NSS se muestran enmascarados (solo los últimos 4 caracteres).
     */
    public function show(Empleado $empleado): JsonResponse
    {
        return response()->json([
            'id' => $empleado->id,
            'datos' => $this->datos($empleado),
            'no_vino' => $empleado->no_vino_en_carga_id !== null,
            'actualizado' => $empleado->updated_at?->toIso8601String(),
            'cambios' => $empleado->cambios()->latest('id')->limit(10)->get()->map(fn ($c) => [
                'campo' => $c->campo,
                'antes' => in_array($c->campo, ['rfc', 'nss'], true) ? null : $c->valor_anterior,
                'despues' => in_array($c->campo, ['rfc', 'nss'], true) ? null : $c->valor_nuevo,
                'oculto' => in_array($c->campo, ['rfc', 'nss'], true),
                'fecha' => $c->created_at?->toIso8601String(),
            ]),
        ]);
    }

    /** Las 22 columnas de la plantilla tal como se guardaron, con el RFC y el NSS enmascarados. */
    private function datos(Empleado $e): array
    {
        $mascara = fn (?string $v) => $v === null ? null : str_repeat('•', max(0, strlen($v) - 4)).substr($v, -4);
        $datos = collect(config('importacion.columnas'))->mapWithKeys(fn ($c) => [$c => $e->getRawOriginal($c)])->all();
        $datos['rfc'] = $mascara($datos['rfc']);
        $datos['nss'] = $mascara($datos['nss']);

        return $datos;
    }
}
