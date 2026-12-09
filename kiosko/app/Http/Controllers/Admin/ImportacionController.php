<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Importacion;
use App\Services\Importacion\Importaciones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ImportacionController extends Controller
{
    public function __construct(private Importaciones $importador) {}

    public function index(): JsonResponse
    {
        return response()->json(Importacion::latest('id')->limit(30)->get()->map(fn ($i) => $this->json($i)));
    }

    public function show(Importacion $importacion): JsonResponse
    {
        return response()->json($this->json($importacion, conVistaPrevia: true));
    }

    /** Sube el archivo (plantilla o saldos de vacaciones; se reconoce solo), lo valida y lo compara. No publica nada. El archivo no se guarda. */
    public function store(Request $request): JsonResponse
    {
        $request->validate(
            ['archivo' => ['required', 'file', 'extensions:xlsx,csv', 'max:20480']],
            ['archivo.extensions' => 'El archivo debe ser .xlsx o .csv.', 'archivo.max' => 'El archivo pesa más de 20 MB.', 'archivo.required' => 'Elige un archivo.'],
        );
        $archivo = $request->file('archivo');
        $imp = $this->importador->cargar($archivo->getRealPath(), $archivo->getClientOriginalName(), $request->user()?->id);

        return response()->json($this->json($imp, conVistaPrevia: true), 201);
    }

    public function publicar(Request $request, Importacion $importacion): JsonResponse
    {
        try {
            $this->importador->publicar($importacion, $request->boolean('confirmar'));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->json($importacion->fresh()));
    }

    public function descartar(Importacion $importacion): JsonResponse
    {
        try {
            $this->importador->descartar($importacion);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->json($importacion->fresh()));
    }

    private function json(Importacion $i, bool $conVistaPrevia = false): array
    {
        $errores = $i->errores ?? [];

        return [
            'id' => $i->id,
            'tipo' => $i->tipo,
            'archivo' => $i->archivo,
            'estado' => $i->estado,
            'total' => $i->total,
            'nuevos' => $i->nuevos,
            'cambios' => $i->cambios,
            'sin_cambios' => $i->sin_cambios,
            'faltantes' => $i->faltantes,
            'requiere_confirmacion' => $i->requiere_confirmacion,
            'avisos' => array_values(array_map(fn ($e) => trim(substr($e, 6)), array_filter($errores, fn ($e) => str_starts_with($e, 'Aviso:')))),
            'errores' => array_values(array_filter($errores, fn ($e) => ! str_starts_with($e, 'Aviso:'))),
            'creada' => $i->created_at?->toIso8601String(),
            'publicada' => $i->publicada_en?->toIso8601String(),
            'vista_previa' => $conVistaPrevia ? $this->importador->vistaPrevia($i) : null,
        ];
    }
}
