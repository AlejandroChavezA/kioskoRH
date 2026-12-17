<?php

namespace App\Support;

use RuntimeException;

/**
 * Lector mínimo de texto de PDF, sin librerías (el servidor no tiene internet y así no se agrega una dependencia).
 * Alcanza para reportes generados por sistemas, como la prenómina del cliente: fuentes con WinAnsiEncoding,
 * contenido con o sin FlateDecode y el texto colocado con Td/Tm. Devuelve cada pedazo de texto con su posición.
 *
 * No soporta: PDFs cifrados, flujos de objetos comprimidos (PDF 1.5+ con /ObjStm), fuentes Identity-H.
 * Si el sistema de nómina cambia de formato y algo de eso aparece, el lector regresa páginas vacías y la
 * prenómina avisa que no pudo leer el archivo.
 */
final class PdfTexto
{
    private string $pdf;

    /** @var array<int, int> número de objeto => posición en el archivo */
    private array $objetos = [];

    private function __construct(string $contenido)
    {
        if (! str_starts_with(ltrim($contenido), '%PDF')) {
            throw new RuntimeException('El archivo no es un PDF.');
        }
        $this->pdf = $contenido;
        preg_match_all('/(?<![0-9])(\d+)\s+\d+\s+obj\b/', $contenido, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[1] as $i => [$num]) {
            $this->objetos[(int) $num] = $m[0][$i][1];   // si se repite (actualización incremental), gana el último
        }
    }

    /**
     * Texto de cada página, en orden: [[['x' => 39.0, 'y' => 746.6, 'texto' => '…'], …], …].
     *
     * @return list<list<array{x: float, y: float, texto: string}>>
     */
    public static function paginas(string $ruta): array
    {
        $contenido = @file_get_contents($ruta);
        if ($contenido === false) {
            throw new RuntimeException("No se pudo leer {$ruta}.");
        }
        $lector = new self($contenido);

        return array_map(fn (int $pagina) => $lector->textoDePagina($pagina), $lector->ordenDePaginas());
    }

    /**
     * Las mismas páginas agrupadas en renglones (misma altura), de arriba abajo y de izquierda a derecha.
     *
     * @return list<list<array{x: float, texto: string}>>
     */
    public static function renglones(string $ruta): array
    {
        $todos = [];
        foreach (self::paginas($ruta) as $pagina) {
            $porAltura = [];
            foreach ($pagina as $pedazo) {
                if (trim($pedazo['texto']) === '') {
                    continue;
                }
                $porAltura[(int) round($pedazo['y'])][] = ['x' => $pedazo['x'], 'texto' => trim($pedazo['texto'])];
            }
            krsort($porAltura);
            foreach ($porAltura as $renglon) {
                usort($renglon, fn ($a, $b) => $a['x'] <=> $b['x']);
                $todos[] = $renglon;
            }
        }

        return $todos;
    }

    private function objeto(int $num): string
    {
        if (! isset($this->objetos[$num])) {
            return '';
        }
        $inicio = $this->objetos[$num];
        $fin = strpos($this->pdf, 'endobj', $inicio);

        return substr($this->pdf, $inicio, ($fin === false ? strlen($this->pdf) : $fin) - $inicio);
    }

    /** @return list<int> números de objeto de las páginas, en el orden del árbol de páginas */
    private function ordenDePaginas(): array
    {
        $raiz = preg_match_all('/\/Root\s+(\d+)\s+\d+\s+R/', $this->pdf, $m) ? (int) end($m[1]) : null;
        $paginas = $raiz && preg_match('/\/Pages\s+(\d+)\s+\d+\s+R/', $this->objeto($raiz), $p)
            ? $this->hojas((int) $p[1], 0)
            : [];
        if ($paginas) {
            return $paginas;
        }
        // sin catálogo legible: las páginas en el orden en que vienen en el archivo
        $sueltas = [];
        foreach ($this->objetos as $num => $pos) {
            if (preg_match('/\/Type\s*\/Page(?!s)\b/', $this->objeto($num))) {
                $sueltas[$pos] = $num;
            }
        }
        ksort($sueltas);

        return array_values($sueltas);
    }

    /** @return list<int> */
    private function hojas(int $num, int $nivel): array
    {
        $obj = $this->objeto($num);
        if ($nivel > 30 || $obj === '') {
            return [];
        }
        if (preg_match('/\/Type\s*\/Page(?!s)\b/', $obj)) {
            return [$num];
        }
        if (! preg_match('/\/Kids\s*\[([^\]]*)\]/', $obj, $k)) {
            return [];
        }
        preg_match_all('/(\d+)\s+\d+\s+R/', $k[1], $hijos);

        return $hijos[1] ? array_merge(...array_map(fn ($h) => $this->hojas((int) $h, $nivel + 1), $hijos[1])) : [];
    }

    /** @return list<array{x: float, y: float, texto: string}> */
    private function textoDePagina(int $pagina): array
    {
        $obj = $this->objeto($pagina);
        if (! preg_match('/\/Contents\s*(\[[^\]]*\]|\d+\s+\d+\s+R)/', $obj, $c)) {
            return [];
        }
        preg_match_all('/(\d+)\s+\d+\s+R/', $c[1], $refs);
        $contenido = implode("\n", array_map(fn ($r) => $this->flujo((int) $r), $refs[1]));

        return $this->interpretar($contenido);
    }

    /** Los datos del stream del objeto, descomprimidos si vienen con FlateDecode */
    private function flujo(int $num): string
    {
        $obj = $this->objeto($num);
        if (! preg_match('/stream\r?\n/', $obj, $m, PREG_OFFSET_CAPTURE)) {
            return '';
        }
        $inicio = $m[0][1] + strlen($m[0][0]);
        $fin = strrpos($obj, 'endstream');
        $datos = rtrim(substr($obj, $inicio, ($fin === false ? strlen($obj) : $fin) - $inicio), "\r\n");
        if (str_contains(substr($obj, 0, $m[0][1]), '/FlateDecode')) {
            $datos = @gzuncompress($datos) ?: (@gzinflate($datos) ?: '');
        }

        return $datos;
    }

    /** Recorre los operadores de texto (BT/ET, Td, TD, Tm, T*, TL, Tj, TJ, ', ") y anota dónde cae cada texto */
    private function interpretar(string $contenido): array
    {
        $patron = '/\((?:[^()\\\\]|\\\\.|\((?:[^()\\\\]|\\\\.)*\))*\)|<<|>>|<[0-9A-Fa-f\s]*>|\[|\]|\/[^\s\/\[\]()<>{}%]+|[-+]?(?:\d+\.?\d*|\.\d+)|[A-Za-z\'"*][A-Za-z0-9*]*/s';
        preg_match_all($patron, $contenido, $m);
        $salida = [];
        $pila = [];
        $tm = $tlm = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
        $interlineado = 0.0;
        $enArreglo = false;
        $arreglo = [];
        $anotar = function (string $texto) use (&$salida, &$tm) {
            $salida[] = ['x' => round($tm[4], 2), 'y' => round($tm[5], 2), 'texto' => $texto];
        };
        foreach ($m[0] as $tok) {
            $c = $tok[0];
            if ($tok === '[') {
                $enArreglo = true;
                $arreglo = [];

                continue;
            }
            if ($tok === ']') {
                $enArreglo = false;
                $pila[] = $arreglo;

                continue;
            }
            if ($c === '(' || ($c === '<' && $tok !== '<<')) {
                $s = $c === '(' ? self::literal($tok) : (string) @hex2bin(preg_replace('/\s+/', '', substr($tok, 1, -1)));
                $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
                $enArreglo ? $arreglo[] = $s : $pila[] = $s;

                continue;
            }
            if (is_numeric($tok)) {
                $enArreglo ? $arreglo[] = (float) $tok : $pila[] = (float) $tok;

                continue;
            }
            if ($c === '/' || $tok === '<<' || $tok === '>>') {
                $pila[] = $tok;

                continue;
            }
            // operador
            $n = count($pila);
            switch ($tok) {
                case 'BT':
                    $tm = $tlm = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
                    break;
                case 'Td':
                case 'TD':
                    if ($n >= 2) {
                        [$tx, $ty] = [(float) $pila[$n - 2], (float) $pila[$n - 1]];
                        if ($tok === 'TD') {
                            $interlineado = -$ty;
                        }
                        $tlm[4] += $tx * $tlm[0] + $ty * $tlm[2];
                        $tlm[5] += $tx * $tlm[1] + $ty * $tlm[3];
                        $tm = $tlm;
                    }
                    break;
                case 'Tm':
                    if ($n >= 6) {
                        $tm = $tlm = array_map('floatval', array_slice($pila, -6));
                    }
                    break;
                case 'TL':
                    if ($n >= 1) {
                        $interlineado = (float) $pila[$n - 1];
                    }
                    break;
                case 'T*':
                    $tlm[5] -= $interlineado;
                    $tm = $tlm;
                    break;
                case 'Tj':
                case "'":
                case '"':
                    if ($tok !== 'Tj') {
                        $tlm[5] -= $interlineado;
                        $tm = $tlm;
                    }
                    if ($n >= 1 && is_string($pila[$n - 1])) {
                        $anotar($pila[$n - 1]);
                    }
                    break;
                case 'TJ':
                    if ($n >= 1 && is_array($pila[$n - 1])) {
                        // los números son ajustes de espacio; uno grande hacia la derecha equivale a un espacio
                        $anotar(implode('', array_map(fn ($p) => is_string($p) ? $p : ($p <= -250 ? ' ' : ''), $pila[$n - 1])));
                    }
                    break;
            }
            $pila = [];
        }

        return $salida;
    }

    /** Quita los paréntesis y resuelve los escapes de una cadena literal de PDF */
    private static function literal(string $tok): string
    {
        $s = substr($tok, 1, -1);

        return preg_replace_callback('/\\\\(\r\n|\r|\n|[0-7]{1,3}|.)/s', function ($m) {
            $e = $m[1];

            return match (true) {
                $e === "\n" || $e === "\r" || $e === "\r\n" => '',
                ctype_digit($e) => chr(octdec($e) & 0xFF),
                default => ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f"][$e] ?? $e,
            };
        }, $s);
    }
}
