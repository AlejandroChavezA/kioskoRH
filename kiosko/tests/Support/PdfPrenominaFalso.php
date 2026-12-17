<?php

namespace Tests\Support;

use Carbon\CarbonImmutable;

/**
 * Arma un PDF con el mismo acomodo que la prenómina del cliente (columnas en las mismas posiciones, saltos de
 * página a media persona, encabezado "Fecha de Asistencia Diaria Del … Al …"), con datos inventados.
 * Lo usan las pruebas y el ejemplo de database/ejemplos/prenomina-ejemplo.pdf. El PDF real nunca va al repo.
 */
final class PdfPrenominaFalso
{
    private const NOMBRES = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

    /**
     * @param  list<array{supervisor?: string, turno?: string, numero: string, nombre: string, dias: array<int, array>}>  $bloques
     *                                                                                                                              dias: 1..7 => ['entrada', 'salida', 'incidencia', 'ordinarias', 'extra', 'extra_pago', 'dobles', 'triples', 'descanso']
     */
    public static function crear(string $ruta, string $lunes, array $bloques, int $renglonesPorPagina = 64, bool $comprimir = true): void
    {
        $ini = CarbonImmutable::parse($lunes);
        $renglones = [
            [[39, 'EMPRESA DE PRUEBA SA DE CV']],
            [[39, 'Prenomina de prueba']],
            [[39, 'Fecha de Asistencia Diaria Del "'.$ini->format('d/m/Y').'" Al "'.$ini->addDays(6)->format('d/m/Y').'"']],
            [[39, 'Código Confidencialidad = HOURLY']],
        ];
        $n = fn ($v) => $v === null ? null : number_format((float) $v, 2, '.', '');
        foreach ($bloques as $b) {
            if (isset($b['supervisor'])) {
                $renglones[] = [[36, 'Supervisor'], [80, '000001'], [153, ':'], [160, $b['supervisor']]];
            }
            if (isset($b['turno'])) {
                $renglones[] = [[54, 'Turno'], [80, '3001'], [121, ':'], [128, $b['turno']]];
            }
            $renglones[] = [[72, 'Número'], [120, $b['numero']], [151, ':'], [158, $b['nombre']]];
            $renglones[] = [[103, 'Dia'], [166, 'Fecha'], [224, 'Entrada'], [259, 'Salida Incidencia'], [332, 'Ordinarias'], [374, 'Hras. Ext'], [414, 'Ext. Pago'], [455, 'Dobles'], [484, 'Triples']];
            foreach ($b['dias'] as $iso => $d) {
                $f = $ini->addDays($iso - 1);
                $r = [[101, self::NOMBRES[$iso]], [(int) $f->format('j') >= 10 ? 178 : 182, $f->format('j')]];
                foreach ([[189, ! empty($d['descanso']) ? 'Descanso' : null], [235, $d['entrada'] ?? null], [262, $d['salida'] ?? null], [289, $d['incidencia'] ?? null],
                    [351, $n($d['ordinarias'] ?? null)], [382, $n($d['extra'] ?? null)], [425, $n($d['extra_pago'] ?? null)], [459, $n($d['dobles'] ?? null)], [494, $n($d['triples'] ?? null)]] as [$x, $v]) {
                    if ($v !== null && $v !== '') {
                        $r[] = [$x, $v];
                    }
                }
                $renglones[] = $r;
            }
            $total = array_sum(array_map(fn ($d) => (float) ($d['ordinarias'] ?? 0), $b['dias']));
            if ($total > 0) {
                $renglones[] = [[347, $n($total)]];
            }
        }
        $renglones[] = [[344, '999.99'], [455, '1.00']];   // total general: el lector no lo debe confundir con nadie

        // páginas
        $paginas = [];
        foreach (array_chunk($renglones, $renglonesPorPagina) as $i => $trozo) {
            $y = 747.0;
            $flujo = "q 1.0000 0 0 1.0000 0 0 cm\n";
            $todo = $i === 0 ? $trozo : [[[39, 'Reporte:'], [521, 'Página'], [557, '#'], [568, (string) ($i + 1)]], ...$trozo];
            foreach ($todo as $r) {
                foreach ($r as $k => [$x, $texto]) {
                    // se usan los dos operadores, como en el reporte real: TJ con ajustes y Tj simple
                    $s = self::cadena($texto);
                    $op = $k % 2 ? "{$s} Tj" : '['.$s.'-5.0000'.self::cadena('').'] TJ';
                    $flujo .= sprintf(" q BT\n/F1 8 Tf\n%.4f %.4f Td  0 Tw\n%s\nET Q\n", $x, $y, $op);
                }
                $y -= 9;
            }
            $flujo .= "Q\n";
            $paginas[] = $flujo;
        }
        file_put_contents($ruta, self::documento($paginas, $comprimir));
    }

    private static function cadena(string $texto): string
    {
        $s = mb_convert_encoding($texto, 'Windows-1252', 'UTF-8');

        return '('.strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']).')';
    }

    /** @param list<string> $paginas */
    private static function documento(array $paginas, bool $comprimir): string
    {
        $objs = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /TrueType /Name /F1 /BaseFont /Arial /Encoding /WinAnsiEncoding >>'];
        $kids = [];
        $num = 4;
        foreach ($paginas as $flujo) {
            $datos = $comprimir ? gzcompress($flujo) : $flujo;
            $objs[$num] = '<< /Type/Page/Parent 2 0 R/MediaBox [0 0 612.0000 792.0000]/Resources << /Font << /F1 3 0 R >> >>/Contents '.($num + 1).' 0 R >>';
            $objs[$num + 1] = '<< /Length '.strlen($datos).($comprimir ? ' /Filter /FlateDecode' : '')." >>\nstream\n{$datos}\nendstream";
            $kids[] = "{$num} 0 R";
            $num += 2;
        }
        $objs[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objs);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $pos = [];
        foreach ($objs as $i => $o) {
            $pos[$i] = strlen($pdf);
            $pdf .= "{$i} 0 obj\n{$o}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref
0 '.(count($objs) + 1)."\n0000000000 65535 f \n";
        foreach ($pos as $p) {
            $pdf .= sprintf("%010d 00000 n \n", $p);
        }

        return $pdf.'trailer
<< /Size '.(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
