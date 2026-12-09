<?php

namespace App\Services;

use App\Models\EvaluacionDesempeno;
use App\Support\Evaluacion;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Llena el formato de Word del cliente ("Evaluación desempeño", .docx) con una evaluación ya enviada.
 * No usa marcadores: busca los campos por su texto y su orden, así la plantilla se queda tal cual la entregó el cliente:
 * - el renglón "Nombre / Puesto / Año / Numero Empleado" de arriba;
 * - las 11 listas desplegables, en orden: 5 metas de la Sección I y las conductas A–F de la Sección II
 *   (se elige la calificación en la lista y se resalta en amarillo el número, como lo marcan a mano);
 * - el "Comentarios" de cada renglón, los dos promedios, Desarrollo, la Evaluación General y los datos de la firma.
 * El archivo se arma en un temporal y se borra al enviarlo; nada se guarda.
 */
class EvaluacionWord
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** Orden en que Word espera las propiedades de un texto (w:rPr); fuera de orden lo marca como dañado */
    private const ORDEN_RPR = ['rStyle', 'rFonts', 'b', 'bCs', 'i', 'iCs', 'caps', 'smallCaps', 'strike', 'dstrike', 'outline', 'shadow', 'emboss', 'imprint', 'noProof', 'snapToGrid', 'vanish', 'webHidden', 'color', 'spacing', 'w', 'kern', 'position', 'sz', 'szCs', 'highlight', 'u', 'effect', 'bdr', 'shd', 'fitText', 'vertAlign', 'rtl', 'cs', 'em', 'lang', 'eastAsianLayout', 'specVanish', 'oMath'];

    private DOMDocument $dom;

    private DOMXPath $xp;

    public static function plantilla(): string
    {
        return (string) config('kiosko.evaluacion.plantilla_word');
    }

    public static function disponible(): bool
    {
        return is_file(self::plantilla());
    }

    public static function nombreArchivo(EvaluacionDesempeno $ev): string
    {
        $e = $ev->empleado;

        return Str::ascii("Evaluacion {$ev->anio} {$e?->numero_nomina} ".Str::limit((string) $e?->nombre, 60, '')).'.docx';
    }

    /** Ruta de un .docx temporal ya lleno (quien lo envía lo borra) */
    public function generar(EvaluacionDesempeno $ev): string
    {
        if (! self::disponible()) {
            throw new RuntimeException('Falta la plantilla de Word de la evaluación: '.self::plantilla());
        }
        $ruta = tempnam(sys_get_temp_dir(), 'eval').'.docx';
        copy(self::plantilla(), $ruta);
        $zip = new ZipArchive;
        if ($zip->open($ruta) !== true) {
            throw new RuntimeException('No se pudo abrir la plantilla de Word.');
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->addFromString('word/document.xml', $this->llenar($xml, $ev));
        $zip->close();

        return $ruta;
    }

    /** Un .zip temporal con un Word por evaluación */
    public function generarVarias(Collection $evs): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'evals').'.zip';
        $zip = new ZipArchive;
        $zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $temporales = [];
        $usados = [];
        foreach ($evs as $ev) {
            $temporales[] = $doc = $this->generar($ev);
            $nombre = self::nombreArchivo($ev);
            $usados[$nombre] = ($usados[$nombre] ?? 0) + 1;
            $zip->addFile($doc, $usados[$nombre] > 1 ? str_replace('.docx', " ({$usados[$nombre]}).docx", $nombre) : $nombre);
        }
        $zip->close();
        array_map('unlink', $temporales);

        return $ruta;
    }

    public function llenar(string $xml, EvaluacionDesempeno $ev): string
    {
        $this->dom = new DOMDocument;
        $this->dom->loadXML($xml, LIBXML_PARSEHUGE);
        $this->xp = new DOMXPath($this->dom);
        $this->xp->registerNamespace('w', self::W);
        $e = $ev->empleado;
        $num = fn ($p) => $p === null ? '' : number_format((float) $p, 2, ',', '.');
        $nivel = fn ($p) => $p === null ? '' : ' ('.Evaluacion::ESCALA_METAS[(int) round((float) $p)][0].')';
        $parrafos = $this->xp->query('//w:body//w:p[not(ancestor::w:txbxContent)]');

        // renglón de arriba: Nombre ____ Puesto ____ Año 2025__ Numero Empleado ____
        foreach ($parrafos as $p) {
            if (str_starts_with(trim($this->texto($p)), 'Nombre:')) {
                $this->encabezado($p, [$e?->nombre.' ', ($e?->puesto ?: '—').' ', $e?->numero_nomina.' '], (string) $ev->anio);
                break;
            }
        }

        // listas desplegables: 5 metas y 6 conductas, en el orden del formato
        $listas = [];
        foreach ($this->xp->query('//w:body//w:p[.//w:ddList]') as $p) {
            $listas[] = $p;
        }
        $metas = array_values($ev->metas ?? []);
        foreach (array_slice($listas, 0, 5) as $i => $p) {
            $m = $metas[$i] ?? null;
            $celda = $this->ancestro($p, 'tc');
            $renglon = $this->ancestro($p, 'tr');
            $primera = $renglon ? $this->xp->query('w:tc', $renglon)->item(0) : null;
            if ($primera && $primera !== $celda) {
                $this->ponerTexto($this->xp->query('.//w:p', $primera)->item(0), $m['nombre'] ?? '');
            }
            $this->calificar($p, $m['calif'] ?? null);
            $this->comentario($celda, $m['comentario'] ?? null);
        }
        $conductas = $ev->conductas ?? [];
        foreach (array_slice($listas, 5, 6) as $i => $p) {
            $c = $conductas[array_keys(Evaluacion::CONDUCTAS)[$i]] ?? null;
            $this->calificar($p, $c['calif'] ?? null);
            $this->comentario($this->ancestro($p, 'tc'), $c['comentario'] ?? null);
        }

        // promedios de la Sección I y II: "Calificación Promedio :  _______"
        $promedios = [$ev->promedio_metas, $ev->promedio_conductas];
        foreach ($this->xp->query('//w:body//w:p[not(ancestor::w:txbxContent)][contains(., "Promedio") and contains(., "___")]') as $i => $p) {
            if ($i < 2) {
                $this->reemplazar($p, '/_{3,}/', $num($promedios[$i]).$nivel($promedios[$i]));
            }
        }

        // III. Metas de desarrollo: el renglón debajo de la instrucción
        foreach ($parrafos as $p) {
            if (str_starts_with(trim($this->texto($p)), 'Habilidades espec')) {
                $sig = $this->siguienteRenglon($this->ancestro($p, 'tr'));
                if ($sig) {
                    $this->ponerTexto($this->xp->query('.//w:p', $sig)->item(0), (string) $ev->desarrollo);
                }
                break;
            }
        }

        // IV. Evaluación general, comentarios y datos de la firma
        foreach ($parrafos as $p) {
            if (str_contains($this->texto($p), 'Final Promedio')) {
                $final = $ev->promedio_final === null ? null : (int) round((float) $ev->promedio_final);
                $this->calificar($p, $final, $ev->promedio_final === null ? '' : $num($ev->promedio_final).'   ');
                $tabla = $this->ancestro($p, 'tbl');
                foreach ($tabla ? $this->xp->query('.//w:p', $tabla) : [] as $q) {
                    if (str_starts_with(trim($this->texto($q)), 'Comentarios')) {
                        $this->despuesDe($q, 'Comentarios', (string) $ev->comentario_final);
                        break;
                    }
                }
                break;
            }
        }
        foreach ($parrafos as $p) {
            if (! str_starts_with(trim($this->texto($p)), 'Supervisor Inmediato')) {
                continue;
            }
            $renglon = $this->ancestro($p, 'tr');
            $valores = ['Nombre' => $e?->nombre, 'Puesto' => $e?->puesto, 'Supervisor Inmediato' => $ev->evaluador?->nombre,
                'Fecha' => $ev->enviada_en?->format('d/m/Y')];
            foreach ([$renglon, $this->siguienteRenglon($renglon)] as $r) {
                foreach ($r ? $this->xp->query('.//w:p', $r) : [] as $q) {
                    $t = trim($this->texto($q));
                    if ($t === 'Num Empleado:') {
                        $this->despuesDe($q, 'Num Empleado', (string) $e?->numero_nomina);
                    }
                    foreach ($valores as $etiqueta => $valor) {
                        if ($t === $etiqueta.':') {
                            $this->despuesDe($q, $etiqueta, (string) $valor);
                        }
                    }
                }
            }
            break;
        }

        return $this->dom->saveXML();
    }

    // --- piezas -----------------------------------------------------------------------------

    private function encabezado(DOMElement $p, array $valores, string $anio): void
    {
        $i = 0;
        foreach ($this->runs($p) as $r) {
            $t = $this->textoRun($r);
            if (preg_match('/_{3,}/', $t) && isset($valores[$i])) {
                $this->textoDe($r, preg_replace('/_{3,}/', $valores[$i++], $t));   // respeta los espacios que separan los campos
            } elseif (preg_match('/^\d{4}$/', $t)) {
                $this->textoDe($r, $anio);
            } elseif (preg_match('/^_{1,2}$/', $t)) {
                $r->parentNode->removeChild($r);
            }
        }
    }

    /** Elige la calificación en la lista desplegable y resalta "(n)" en "(1) (2) (3) (4) (5)" */
    private function calificar(DOMElement $p, ?int $n, string $antes = ''): void
    {
        $lista = $this->xp->query('.//w:ddList', $p)->item(0);
        if ($lista) {
            foreach ($this->xp->query('w:result', $lista) as $viejo) {
                $lista->removeChild($viejo);
            }
            if ($n) {
                $res = $this->dom->createElementNS(self::W, 'w:result');
                $res->setAttributeNS(self::W, 'w:val', (string) $n);
                $lista->insertBefore($res, $lista->firstChild);
            }
        }

        // los runs que forman "(1) … (5)"
        $runs = $this->runs($p);
        $tramo = [];
        $junto = '';
        foreach ($runs as $r) {
            $t = $this->textoRun($r);
            if (! $tramo && ! str_contains($t, '(1')) {
                continue;
            }
            $tramo[] = $r;
            $junto .= $t;
            if (str_contains($junto, '(5)')) {
                break;
            }
        }
        if (! $tramo || ! str_contains($junto, '(5)')) {
            return;
        }
        $previo = substr($junto, 0, strpos($junto, '(1'));
        $resto = preg_replace('/^\s*\(5\)/', '', substr($junto, strpos($junto, '(5)') + 3));   // el formato trae un "(5)" repetido
        $base = $this->rpr($tramo[0], quitar: ['highlight']);
        $primero = $tramo[0];
        $nuevos = [];
        if ($previo !== '') {
            $nuevos[] = $this->run($previo, $base);
        }
        if ($antes !== '') {
            $nuevos[] = $this->run($antes, $this->rpr($tramo[0], quitar: ['highlight'], poner: ['b' => null]));
        }
        foreach (range(1, 5) as $k) {
            $nuevos[] = $k === $n
                ? $this->run("({$k})", $this->rpr($tramo[0], poner: ['b' => null, 'highlight' => 'yellow']))
                : $this->run("({$k})", $base);
            if ($k < 5) {
                $nuevos[] = $this->run(' ', $base);
            }
        }
        if ($resto !== '') {
            $r = $this->run(ltrim($resto), $base);
            if (str_contains($resto, 'Comentarios')) {   // si el comentario va en el mismo párrafo, en su propia línea
                $r->insertBefore($this->dom->createElementNS(self::W, 'w:br'), $r->getElementsByTagNameNS(self::W, 't')->item(0));
            }
            $nuevos[] = $r;
        }
        foreach ($nuevos as $r) {
            $primero->parentNode->insertBefore($r, $primero);
        }
        foreach ($tramo as $r) {
            $r->parentNode->removeChild($r);
        }
    }

    private function comentario(?DOMElement $celda, ?string $texto): void
    {
        foreach ($celda ? $this->xp->query('.//w:p', $celda) : [] as $q) {
            if (str_contains($this->texto($q), 'Comentarios')) {
                $this->despuesDe($q, 'Comentarios', (string) $texto);

                return;
            }
        }
    }

    /** "Etiqueta: ___ :" → "Etiqueta: valor" (quita lo que solo eran espacios, dos puntos o rayitas) */
    private function despuesDe(DOMElement $p, string $etiqueta, string $valor): void
    {
        $runs = $this->runs($p);
        $junto = '';
        foreach ($runs as $i => $r) {
            $t = $this->textoRun($r);
            $pos = strpos($junto.$t, $etiqueta);
            $junto .= $t;
            if ($pos === false) {
                continue;
            }
            $fin = $pos + strlen($etiqueta) - (strlen($junto) - strlen($t));
            $this->textoDe($r, substr($t, 0, $fin).': ');
            for ($j = $i + 1; $j < count($runs) && preg_match('/^[\s:_]*$/', $this->textoRun($runs[$j])); $j++) {
                $runs[$j]->parentNode->removeChild($runs[$j]);
            }
            if (trim($valor) !== '') {
                $nuevo = $this->run($valor, $this->rpr($r, quitar: ['b', 'bCs', 'u', 'highlight']));
                $r->parentNode->insertBefore($nuevo, $r->nextSibling);
            }

            return;
        }
    }

    private function reemplazar(DOMElement $p, string $patron, string $valor): void
    {
        foreach ($this->runs($p) as $r) {
            $t = $this->textoRun($r);
            if (preg_match($patron, $t)) {
                $this->textoDe($r, preg_replace($patron, $valor, $t, 1));

                return;
            }
        }
    }

    /** Deja el párrafo con este texto (con saltos de línea), con el formato de su primer texto */
    private function ponerTexto(?DOMElement $p, string $valor): void
    {
        if (! $p) {
            return;
        }
        $runs = $this->runs($p);
        $rpr = $runs ? $this->rpr($runs[0]) : $this->rprDeParrafo($p);
        foreach ($runs as $r) {
            $r->parentNode->removeChild($r);
        }
        if (trim($valor) !== '') {
            $p->appendChild($this->run($valor, $rpr));
        }
    }

    // --- utilidades de OOXML ----------------------------------------------------------------

    private function texto(DOMElement $p): string
    {
        $t = '';
        foreach ($this->xp->query('.//w:t[not(ancestor::w:txbxContent)]', $p) as $n) {
            $t .= $n->textContent;
        }

        return $t;
    }

    /** runs con texto del párrafo (sin los de cuadros de texto) */
    private function runs(DOMElement $p): array
    {
        $out = [];
        foreach ($this->xp->query('.//w:r[w:t][not(ancestor::w:txbxContent)]', $p) as $r) {
            $out[] = $r;
        }

        return $out;
    }

    private function textoRun(DOMElement $r): string
    {
        $t = '';
        foreach ($this->xp->query('w:t', $r) as $n) {
            $t .= $n->textContent;
        }

        return $t;
    }

    private function textoDe(DOMElement $r, string $texto): void
    {
        $ts = iterator_to_array($this->xp->query('w:t', $r));
        foreach (array_slice($ts, 1) as $n) {
            $r->removeChild($n);
        }
        $ts[0]->textContent = $texto;
        $ts[0]->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
    }

    private function run(string $texto, ?DOMElement $rpr): DOMElement
    {
        $r = $this->dom->createElementNS(self::W, 'w:r');
        if ($rpr) {
            $r->appendChild($rpr->cloneNode(true));   // copia: el mismo formato se usa en varios runs
        }
        foreach (preg_split('/\R/u', $texto) as $i => $linea) {
            if ($i > 0) {
                $r->appendChild($this->dom->createElementNS(self::W, 'w:br'));
            }
            $t = $this->dom->createElementNS(self::W, 'w:t');
            $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            $t->textContent = $linea;
            $r->appendChild($t);
        }

        return $r;
    }

    /** Copia del formato de un run, quitando o poniendo propiedades en el orden que pide Word */
    private function rpr(DOMElement $r, array $quitar = [], array $poner = []): ?DOMElement
    {
        $viejo = $this->xp->query('w:rPr', $r)->item(0);
        $rpr = $viejo ? $viejo->cloneNode(true) : $this->dom->createElementNS(self::W, 'w:rPr');
        foreach (array_merge($quitar, array_keys($poner)) as $nombre) {
            foreach ($this->xp->query('w:'.$nombre, $rpr) as $n) {
                $rpr->removeChild($n);
            }
        }
        foreach ($poner as $nombre => $val) {
            $el = $this->dom->createElementNS(self::W, 'w:'.$nombre);
            if ($val !== null) {
                $el->setAttributeNS(self::W, 'w:val', $val);
            }
            $lugar = array_search($nombre, self::ORDEN_RPR, true);
            $antesDe = null;
            foreach ($rpr->childNodes as $hijo) {
                if ($hijo instanceof DOMElement && array_search($hijo->localName, self::ORDEN_RPR, true) > $lugar) {
                    $antesDe = $hijo;
                    break;
                }
            }
            $rpr->insertBefore($el, $antesDe);
        }

        return $rpr->hasChildNodes() ? $rpr : null;
    }

    /** Formato de texto de un párrafo vacío (su marca de párrafo), para escribir con la misma letra */
    private function rprDeParrafo(DOMElement $p): ?DOMElement
    {
        $marca = $this->xp->query('w:pPr/w:rPr', $p)->item(0);
        if (! $marca) {
            return null;
        }
        $rpr = $this->dom->createElementNS(self::W, 'w:rPr');
        foreach ($marca->childNodes as $hijo) {
            if ($hijo instanceof DOMElement && in_array($hijo->localName, self::ORDEN_RPR, true)) {
                $rpr->appendChild($hijo->cloneNode(true));
            }
        }

        return $rpr->hasChildNodes() ? $rpr : null;
    }

    private function ancestro(DOMElement $n, string $local): ?DOMElement
    {
        for ($x = $n->parentNode; $x instanceof DOMElement; $x = $x->parentNode) {
            if ($x->localName === $local && $x->namespaceURI === self::W) {
                return $x;
            }
        }

        return null;
    }

    private function siguienteRenglon(?DOMElement $tr): ?DOMElement
    {
        for ($x = $tr?->nextSibling; $x; $x = $x->nextSibling) {
            if ($x instanceof DOMElement && $x->localName === 'tr') {
                return $x;
            }
        }

        return null;
    }
}
