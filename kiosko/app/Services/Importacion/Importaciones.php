<?php

namespace App\Services\Importacion;

use App\Models\Importacion;

/**
 * Elige el importador según el archivo (al cargar) o según el tipo de la carga (al publicar o descartar).
 * El archivo de saldos de vacaciones se reconoce porque trae la columna de saldo; cualquier otro es plantilla.
 */
class Importaciones
{
    public function __construct(private ImportadorPlantilla $plantilla, private ImportadorSaldos $saldos) {}

    public function cargar(string $ruta, ?string $nombreOriginal = null, ?int $userId = null): Importacion
    {
        $importador = $this->saldos->reconoce($ruta, $nombreOriginal) ? $this->saldos : $this->plantilla;

        return $importador->cargar($ruta, $nombreOriginal, $userId);
    }

    public function para(Importacion $imp): ImportadorPlantilla|ImportadorSaldos
    {
        return $imp->tipo === ImportadorSaldos::TIPO ? $this->saldos : $this->plantilla;
    }

    public function publicar(Importacion $imp, bool $confirmado = false): Importacion
    {
        return $this->para($imp)->publicar($imp, $confirmado);
    }

    public function descartar(Importacion $imp): Importacion
    {
        return $this->para($imp)->descartar($imp);
    }

    public function vistaPrevia(Importacion $imp): array
    {
        return $this->para($imp)->vistaPrevia($imp);
    }
}
