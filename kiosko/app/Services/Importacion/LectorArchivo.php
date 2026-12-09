<?php

namespace App\Services\Importacion;

use InvalidArgumentException;
use OpenSpout\Reader\CSV\Options as OpcionesCsv;
use OpenSpout\Reader\CSV\Reader as LectorCsv;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\XLSX\Reader as LectorXlsx;

/**
 * Lee la primera hoja de un .xlsx o un .csv renglón por renglón (sin cargar todo en memoria).
 * Los CSV que guarda Excel en español suelen venir en Windows-1252 y a veces separados por ";":
 * ambos casos se detectan solos.
 */
class LectorArchivo
{
    /** @return \Generator<int, array<int, mixed>> número de fila (1 = encabezado) => celdas */
    public function filas(string $ruta, ?string $nombreOriginal = null): \Generator
    {
        if (! is_readable($ruta)) {
            throw new InvalidArgumentException("No se puede leer el archivo: {$ruta}");
        }

        $lector = $this->crearLector($ruta, $nombreOriginal ?? $ruta);
        $lector->open($ruta);

        try {
            foreach ($lector->getSheetIterator() as $hoja) {
                $n = 0;
                foreach ($hoja->getRowIterator() as $fila) {
                    $n++;
                    yield $n => $fila->toArray();
                }
                break; // solo la primera hoja
            }
        } finally {
            $lector->close();
        }
    }

    private function crearLector(string $ruta, string $nombre): ReaderInterface
    {
        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));

        return match ($ext) {
            'xlsx' => new LectorXlsx,
            'csv', 'txt' => new LectorCsv($this->opcionesCsv($ruta)),
            'xls' => throw new InvalidArgumentException('El formato .xls (Excel 97-2003) no se admite. Guarda el archivo como .xlsx o .csv.'),
            default => throw new InvalidArgumentException("Formato no admitido: .{$ext}. Usa .xlsx o .csv."),
        };
    }

    private function opcionesCsv(string $ruta): OpcionesCsv
    {
        $muestra = (string) file_get_contents($ruta, false, null, 0, 65536);
        $muestra = preg_replace('/^\xEF\xBB\xBF/', '', $muestra);
        $primera = strtok($muestra, "\r\n") ?: '';

        return new OpcionesCsv(
            FIELD_DELIMITER: substr_count($primera, ';') > substr_count($primera, ',') ? ';' : ',',
            ENCODING: mb_check_encoding($muestra, 'UTF-8') ? 'UTF-8' : 'Windows-1252',
        );
    }
}
