<!doctype html>
<html lang="es-MX">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Evaluaciones de desempeño ({{ $evaluaciones->count() }})</title>
<style>
  @font-face { font-family: Roboto; src: url("{{ asset('assets/fonts/roboto-latin.woff2') }}") format("woff2"); font-weight: 300 700; }
  * { box-sizing: border-box; margin: 0; }
  body { font-family: Roboto, system-ui, sans-serif; color: #00293F; background: #E9EBE6; }
  .barra { position: sticky; top: 0; z-index: 1; display: flex; align-items: center; gap: 16px; flex-wrap: wrap; padding: 14px 24px; background: #00293F; color: #fff; }
  .barra p { flex: 1; min-width: 280px; font-size: 14px; line-height: 1.4; color: #D6E6EC; }
  .barra b { color: #fff; }
  .barra button { font: inherit; font-weight: 700; font-size: 15px; border: 0; border-radius: 10px; padding: 10px 18px; cursor: pointer; background: #fff; color: #00293F; }
  .barra button.prim { background: #F5821F; }
  .eval { width: 21.59cm; margin: 24px auto; padding: 1.4cm 1.5cm; background: #fff; box-shadow: 0 4px 18px rgba(0,41,63,.12); font-size: 9.5pt; line-height: 1.35; }
  .titulo { display: flex; justify-content: space-between; align-items: baseline; border-bottom: 2px solid #006283; padding-bottom: 6px; margin-bottom: 10px; }
  .titulo h1 { font-size: 14pt; }
  .titulo span { font-size: 8.5pt; color: #5A6B75; }
  .datos { display: grid; grid-template-columns: 2.2fr 1.6fr .7fr 1fr; gap: 4px 14px; margin-bottom: 12px; }
  .datos div { border-bottom: 1px solid #00293F; padding: 2px 0; }
  .datos small { display: block; font-size: 7.5pt; color: #5A6B75; }
  h2 { font-size: 10.5pt; background: #00293F; color: #fff; padding: 4px 8px; margin: 12px 0 6px; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #9AA6AC; padding: 4px 6px; vertical-align: top; text-align: left; }
  th { background: #EEF2F4; font-size: 8pt; }
  td.c { text-align: center; width: 26px; font-size: 9pt; }
  td.c.x { background: #D6E6EC; font-weight: 700; outline: 2px solid #00293F; outline-offset: -3px; }
  .conducta b { display: block; }
  .conducta ul { margin: 2px 0 0 14px; padding: 0; font-size: 7.6pt; color: #33475B; }
  .coment { font-size: 8.6pt; }
  .prom { text-align: right; font-weight: 700; margin-top: 4px; }
  .escala { font-size: 7.6pt; color: #33475B; margin-bottom: 4px; }
  .caja { border: 1px solid #9AA6AC; min-height: 1.4cm; padding: 6px 8px; white-space: pre-wrap; }
  .final { display: flex; gap: 18px; align-items: center; border: 2px solid #00293F; padding: 8px 10px; margin-top: 6px; }
  .final b { font-size: 13pt; }
  .firmas { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 26px; margin-top: 1.5cm; text-align: center; font-size: 8.6pt; }
  .firmas div { border-top: 1px solid #00293F; padding-top: 4px; }
  .nota { margin-top: 10px; font-size: 7.6pt; color: #5A6B75; }
  .salto { break-before: page; page-break-before: always; }
  @page { size: letter; margin: 0; }
  @media print {
    body { background: #fff; }
    .barra { display: none; }
    .eval { margin: 0; box-shadow: none; break-after: page; page-break-after: always; }
    .eval:last-child { break-after: auto; page-break-after: auto; }
    h2, tr { break-inside: avoid; }
  }
</style>
</head>
<body>
<div class="barra">
  <p><b>{{ $evaluaciones->count() }} {{ $evaluaciones->count() === 1 ? 'evaluación' : 'evaluaciones' }}</b> ya llenas, listas para firmar. Cada una empieza en hoja nueva.
    Al terminar, regresa al panel y confirma que salieron bien.</p>
  <button class="prim" onclick="window.print()">Imprimir</button>
  <button onclick="window.close()">Cerrar</button>
</div>

@foreach ($evaluaciones as $ev)
  @php
    $e = $ev->empleado;
    $nivel = fn (?float $p) => $p ? $escala[(int) round($p)][0] : '';
    $num = fn (?float $p) => $p === null ? '—' : number_format($p, 2, ',', '.');   // con coma decimal, como en el resto del sistema
    $cal = fn (?int $c) => collect(range(1, 5))->map(fn ($n) => '<td class="c'.($c === $n ? ' x' : '').'">'.($c === $n ? '('.$n.')' : $n).'</td>')->implode('');
  @endphp
  <section class="eval">
    <div class="titulo"><h1>Revisión del Plan Individual de Desempeño</h1><span>Folio {{ $ev->folio }}</span></div>
    <div class="datos">
      <div><small>Nombre</small>{{ $e->nombre }}</div>
      <div><small>Puesto</small>{{ $e->puesto ?: ' ' }}</div>
      <div><small>Año</small>{{ $ev->anio }}</div>
      <div><small>Número de empleado</small>{{ $e->numero_nomina }}</div>
    </div>
    <p class="escala">Escala: (1) Excelente · (2) Muy bueno · (3) Bueno, promedio · (4) Deficiencias · (5) Mal desempeño</p>

    <h2>Sección I. Metas de desempeño: cumplimiento de métricos alineados a su rol</h2>
    <table>
      <thead><tr><th>Meta</th><th colspan="5" style="text-align:center">Calificación</th><th>Comentarios</th></tr></thead>
      <tbody>
        @foreach ($ev->metas ?? [] as $m)
          <tr><td style="width:24%"><b>{{ $m['nombre'] }}</b></td>{!! $cal($m['calif']) !!}<td class="coment">{{ $m['comentario'] }}</td></tr>
        @endforeach
      </tbody>
    </table>
    <p class="prom">Calificación promedio Sección I: {{ $num($ev->promedio_metas) }} {{ $nivel($ev->promedio_metas) ? '('.$nivel($ev->promedio_metas).')' : '' }}</p>

    <h2>Sección II. Comportamientos de Visteon</h2>
    <table>
      <thead><tr><th>Comportamiento</th><th colspan="5" style="text-align:center">Calificación</th><th>Comentarios</th></tr></thead>
      <tbody>
        @foreach ($conductas as $k => [$titulo, $lema, $puntos])
          <tr>
            <td class="conducta" style="width:40%"><b>{{ $k }}) {{ $titulo }}: {{ $lema }}</b><ul>@foreach ($puntos as $p)<li>{{ $p }}</li>@endforeach</ul></td>
            {!! $cal($ev->conductas[$k]['calif'] ?? null) !!}
            <td class="coment">{{ $ev->conductas[$k]['comentario'] ?? '' }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
    <p class="prom">Calificación promedio Sección II: {{ $num($ev->promedio_conductas) }} {{ $nivel($ev->promedio_conductas) ? '('.$nivel($ev->promedio_conductas).')' : '' }}</p>

    <h2>Sección III. Año actual: metas de desarrollo</h2>
    <p class="escala">Habilidades específicas que le hagan falta o que aumenten sus habilidades y conocimientos para el logro de las metas de desempeño, construyendo capacidades que le ayuden a desarrollarse para posiciones futuras.</p>
    <div class="caja">{{ $ev->desarrollo }}</div>

    <h2>Sección IV. Evaluación general (Secciones I y II)</h2>
    <div class="final"><span>Calificación final promedio</span><b>{{ $num($ev->promedio_final) }}</b><span>{{ $nivel($ev->promedio_final) }}</span></div>
    <p class="escala" style="margin-top:6px">Comentarios</p>
    <div class="caja">{{ $ev->comentario_final }}</div>

    <div class="datos" style="margin-top:14px; grid-template-columns: 2fr 1fr;">
      <div><small>Supervisor inmediato</small>{{ $ev->evaluador?->nombre }}</div>
      <div><small>Fecha de la evaluación</small>{{ $fecha($ev->enviada_en) }}</div>
    </div>
    <div class="firmas">
      <div>Firma del empleado<br>Fecha: ____________</div>
      <div>Recursos Humanos<br>Fecha: ____________</div>
      <div>Firma del gerente<br>Fecha: ____________</div>
    </div>
    <p class="nota">Llenada en el kiosco por {{ $ev->evaluador?->nombre }} el {{ $fecha($ev->enviada_en) }}.
      @if ($ev->confirmada_en) El empleado la leyó y la confirmó en el kiosco el {{ $fecha($ev->confirmada_en) }}. @else El empleado todavía no la confirma en el kiosco. @endif</p>
  </section>
@endforeach

<script>
  window.addEventListener("load", () => setTimeout(() => window.print(), 300));
</script>
</body>
</html>
