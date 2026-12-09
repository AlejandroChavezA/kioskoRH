<?php

namespace App\Services\Importacion;

use Carbon\CarbonImmutable;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Str;
use Stringable;

/**
 * Convierte encabezados y celdas del archivo a valores limpios y comparables.
 * Dos cargas del mismo dato deben producir exactamente el mismo valor, o la huella cambiaría sin motivo.
 */
class Normalizador
{
    /** Primeras tres letras del mes, en español y en inglés (sin acentos). */
    private const MESES = [
        'ene' => 1, 'jan' => 1, 'feb' => 2, 'mar' => 3, 'abr' => 4, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'ago' => 8, 'aug' => 8, 'sep' => 9, 'set' => 9, 'oct' => 10, 'nov' => 11, 'dic' => 12, 'dec' => 12,
    ];

    public function __construct(private array $config) {}

    /**
     * Cualquier celda como texto. Excel puede entregar fechas (DateTimeImmutable), horas o duraciones
     * (DateInterval) y errores de fórmula (#N/A) como objetos, que no se pueden convertir con (string).
     */
    public static function comoTexto(mixed $celda): string
    {
        return match (true) {
            $celda === null => '',
            $celda instanceof DateTimeInterface => $celda->format('Y-m-d'),
            $celda instanceof DateInterval => $celda->format('%H:%I'),
            is_bool($celda) => $celda ? '1' : '0',
            is_scalar($celda), $celda instanceof Stringable => (string) $celda,
            default => '',
        };
    }

    public static function vacia(mixed $celda): bool
    {
        return trim(self::comoTexto($celda)) === '';
    }

    /** "R.F.C." → "rfc", "# de Seguro Social" → "de seguro social", "C. Postal" → "c postal". */
    public static function encabezado(mixed $texto): string
    {
        $t = Str::lower(Str::ascii(trim(self::comoTexto($texto))));
        $t = str_replace('.', '', $t);
        $t = preg_replace('/[^a-z0-9]+/', ' ', $t);

        return trim(preg_replace('/\s+/', ' ', $t));
    }

    /**
     * Relaciona cada posición del encabezado con una columna.
     *
     * @return array{0: array<int, string>, 1: array<int, string>} [posición => columna, encabezados no reconocidos]
     */
    public function mapearEncabezados(array $celdas): array
    {
        $mapa = [];
        $vistos = [];
        $desconocidos = [];

        foreach ($celdas as $i => $celda) {
            $clave = self::encabezado($celda);
            if ($clave === '') {
                continue;
            }
            // un encabezado repetido ("Teléfono" dos veces) se busca como "telefono 2", "telefono 3"...
            $vistos[$clave] = ($vistos[$clave] ?? 0) + 1;
            $buscar = $vistos[$clave] > 1 ? "{$clave} {$vistos[$clave]}" : $clave;

            $columna = $this->config['encabezados'][$buscar] ?? null;
            if ($columna === null || in_array($columna, $mapa, true)) {
                $desconocidos[] = trim(self::comoTexto($celda));

                continue;
            }
            $mapa[$i] = $columna;
        }

        return [$mapa, $desconocidos];
    }

    /**
     * @return array{0: array<string, ?string>, 1: list<string>} [valores por columna, errores de la fila]
     */
    public function fila(array $celdas, array $mapa): array
    {
        $valores = array_fill_keys($this->config['columnas'], null);
        $errores = [];

        foreach ($mapa as $i => $columna) {
            $crudo = $celdas[$i] ?? null;
            if (in_array($columna, $this->config['fechas'], true)) {
                [$valores[$columna], $ok] = $this->fecha($crudo);
                if (! $ok) {
                    $errores[] = "{$columna}: fecha no válida \"{$this->texto($crudo)}\"";
                }

                continue;
            }
            $valores[$columna] = $this->valor($columna, $crudo);
        }

        $valores['planta'] ??= $this->config['planta_predeterminada'];

        return [$valores, $errores];
    }

    private function valor(string $columna, mixed $crudo): ?string
    {
        $t = $this->texto($crudo);
        if ($t === null) {
            return null;
        }

        return match ($columna) {
            'numero_nomina', 'clave_supervisor' => $this->rellenar($t, $this->config['digitos_numero_nomina']),
            'planta', 'rfc' => Str::upper(str_replace(' ', '', $t)),
            'nss' => $this->rellenar(preg_replace('/\D/', '', $t), 11),
            'codigo_postal' => $this->rellenar(preg_replace('/\D/', '', $t), 5),
            'telefono', 'telefono_2' => preg_replace('/[^\d+]/', '', $t) ?: null,
            default => $t,
        };
    }

    /** Texto limpio: sin espacios dobles, y los números de Excel sin ".0" (123.0 → "123"). */
    private function texto(mixed $crudo): ?string
    {
        if ($crudo === null) {
            return null;
        }
        if (is_float($crudo) && floor($crudo) === $crudo && abs($crudo) < 1e15) {
            $crudo = (int) $crudo;
        }
        $t = trim(preg_replace('/\s+/u', ' ', self::comoTexto($crudo)));

        return $t === '' ? null : $t;
    }

    /** Excel quita los ceros a la izquierda: "123" → "000123". */
    private function rellenar(?string $t, int $digitos): ?string
    {
        if ($t === null || $t === '') {
            return null;
        }

        return $digitos > 0 && ctype_digit($t) ? str_pad($t, $digitos, '0', STR_PAD_LEFT) : $t;
    }

    /** @return array{0: ?string, 1: bool} [fecha Y-m-d, si se pudo leer] */
    private function fecha(mixed $crudo): array
    {
        if ($crudo === null || $crudo === '') {
            return [null, true];
        }
        if ($crudo instanceof DateTimeInterface) {
            return [$crudo->format('Y-m-d'), true];
        }
        // número de serie de Excel (días desde 1899-12-30)
        if (! is_scalar($crudo)) {
            return [null, false];
        }
        if (is_int($crudo) || is_float($crudo) || ctype_digit(trim((string) $crudo))) {
            $serie = (int) $crudo;
            if ($serie > 0 && $serie < 2958466) {
                return [CarbonImmutable::create(1899, 12, 30)->addDays($serie)->format('Y-m-d'), true];
            }

            return [null, false];
        }

        $t = trim((string) $crudo);

        // día, mes y año escritos como texto: "16/Ago/75", "5-ene-2019", "16 agosto 1975", "16/08/75"
        if (preg_match('/^(\d{1,2})\s*[\/\-. ]\s*([[:alpha:]]+|\d{1,2})\.?\s*[\/\-. ]\s*(\d{2}|\d{4})$/u', $t, $m)) {
            $mes = ctype_digit($m[2]) ? (int) $m[2] : (self::MESES[substr(Str::lower(Str::ascii($m[2])), 0, 3)] ?? 0);
            $anio = (int) $m[3];
            if (strlen($m[3]) === 2) {
                // dos dígitos: si no ha llegado ese año en este siglo, es del 2000; si no, del 1900 ("75" → 1975, "19" → 2019)
                $anio += $anio <= (int) date('y') ? 2000 : 1900;
            }
            if ($mes >= 1 && $mes <= 12 && checkdate($mes, (int) $m[1], $anio)) {
                return [sprintf('%04d-%02d-%02d', $anio, $mes, (int) $m[1]), true];
            }

            return [null, false];
        }

        foreach (['Y-m-d', 'Y/m/d'] as $formato) {
            $d = \DateTimeImmutable::createFromFormat('!'.$formato, $t);
            $err = \DateTimeImmutable::getLastErrors();
            if ($d && (! $err || ($err['warning_count'] === 0 && $err['error_count'] === 0))) {
                return [$d->format('Y-m-d'), true];
            }
        }

        return [null, false];
    }

    /** sha256 de todas las columnas de datos en orden fijo. */
    public function huella(array $valores): string
    {
        $partes = array_map(fn ($c) => $valores[$c] ?? "\0", $this->config['columnas']);

        return hash('sha256', implode("\x1F", $partes));
    }
}
