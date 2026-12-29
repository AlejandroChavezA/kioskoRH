<!doctype html>
<html lang="es-MX">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Cartas por imprimir ({{ $cartas->count() }})</title>
<style>
  @font-face { font-family: Roboto; src: url("{{ asset('assets/fonts/roboto-latin.woff2') }}") format("woff2"); font-weight: 300 700; }
  * { box-sizing: border-box; margin: 0; }
  body { font-family: Roboto, system-ui, sans-serif; color: #00293F; background: #E9EBE6; }
  .barra { position: sticky; top: 0; z-index: 1; display: flex; align-items: center; gap: 16px; flex-wrap: wrap; padding: 14px 24px; background: #00293F; color: #fff; }
  .barra p { flex: 1; min-width: 280px; font-size: 14px; line-height: 1.4; color: #D6E6EC; }
  .barra b { color: #fff; }
  .barra button { font: inherit; font-weight: 700; font-size: 15px; border: 0; border-radius: 10px; padding: 10px 18px; cursor: pointer; background: #fff; color: #00293F; }
  .barra button.prim { background: #F5821F; color: #00293F; }

  /* Hoja carta con el membrete del cliente ("Visteon Letterhead"): logo arriba a la izquierda y barra abajo,
     en las medidas del archivo de Word. El texto es el de su "Constancia Normal". */
  .hoja { position: relative; width: 21.59cm; height: 27.94cm; overflow: hidden; margin: 24px auto; padding: 4.6cm 2.6cm 3cm; background: #fff; box-shadow: 0 4px 18px rgba(0,41,63,.12); font-size: 12pt; line-height: 1.5; color: #000; }
  .logo { position: absolute; left: 1.55cm; top: 1.54cm; width: 6.29cm; height: 1.33cm; }
  .empresa { position: absolute; left: 2.6cm; top: 1.8cm; font-size: 16pt; font-weight: 700; color: #00293F; }
  /* datos de la empresa, arriba a la derecha a la altura del logo, con una línea naranja de acento */
  .remitente { position: absolute; right: 1.6cm; top: 1.5cm; max-width: 8.4cm; padding-right: .3cm; border-right: 2px solid #F5821F; text-align: right; font-size: 7.5pt; line-height: 1.45; color: #4A5D68; }
  .remitente b { display: block; margin-bottom: 1px; font-size: 8.5pt; color: #00293F; letter-spacing: .02em; }
  .folio { position: absolute; left: 1.9cm; bottom: 1.45cm; font-size: 7pt; color: #9AA6AC; }
  .pie { position: absolute; left: 0; right: 0; bottom: .32cm; height: .95cm; color: #fff; }
  .pie img { position: absolute; inset: 0; width: 100%; height: 100%; }
  .pie span { position: absolute; top: 0; bottom: 0; display: flex; align-items: center; white-space: pre; }
  .pie .dir { left: 1.9cm; font-size: 10pt; }
  .pie .web { left: 77.6%; right: 0; justify-content: center; font-size: 12pt; }
  .fecha { text-align: right; margin-bottom: .9cm; }
  .saludo { margin-bottom: .5cm; }
  .datos { display: grid; grid-template-columns: 6cm 1fr; column-gap: .4cm; margin: .9cm 0 0 .2cm; }
  .datos dt { font-weight: 700; }
  .datos .sep { margin-top: .55cm; }
  .datos dd { margin: 0; }
  .llenar { display: inline-block; min-width: 5cm; border-bottom: 1px solid #000; }
  .llenar.salario { min-width: 6.5cm; height: 1.2em; }
  .texto { margin-top: .8cm; }
  .firma { position: absolute; left: 0; right: 0; bottom: 4.2cm; text-align: center; font-weight: 700; font-size: 11pt; }
  .firma .linea { width: 7.5cm; margin: 1.6cm auto .25cm; border-top: 1px solid #000; }
  @page { size: letter; margin: 0; }
  @media print {
    body { background: #fff; }
    .barra { display: none; }
    .hoja { margin: 0; box-shadow: none; page-break-after: always; break-after: page; }
    .hoja:last-child { page-break-after: auto; break-after: auto; }
    .pie { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }
</style>
</head>
<body>
<div class="barra">
  <p><b>{{ $cartas->count() }} {{ $cartas->count() === 1 ? 'carta' : 'cartas' }}, una por hoja.</b>
    @if ($cartas->contains('constancia', 'salario'))
      Las cartas con salario salen con el espacio en blanco: escríbelo antes de entregarlas.
    @endif
    Al terminar, regresa al panel y confirma que salieron bien.</p>
  <button class="prim" onclick="window.print()">Imprimir</button>
  <button onclick="window.close()">Cerrar</button>
</div>

@foreach ($cartas as $c)
  <section class="hoja">
    @if ($membrete)
      <img class="logo" src="{{ asset('assets/membrete/logo.svg') }}" alt="Visteon">
    @else
      <span class="empresa">{{ $empresa }}</span>
    @endif
    @if ($remitente)
      <div class="remitente"><b>{{ $remitente[0] }}</b>@foreach (array_slice($remitente, 1) as $linea){{ $linea }}@if (! $loop->last)<br>@endif @endforeach</div>
    @endif
    <span class="folio">{{ $c['folio'] }}</span>

    <p class="fecha">{{ $hoy }}</p>
    <p class="saludo">{{ mb_strtoupper($c['dirigida']) }}:</p>
    <p>Por medio de la presente hacemos constar que la siguiente persona es empleada de {{ $empresa }},</p>

    <dl class="datos">
      @foreach ($c['datos'] as $grupo)
        @foreach ($grupo as $i => [$etiqueta, $valor])
          <dt @class(['sep' => $i === 0 && ! $loop->parent->first])>{{ mb_strtoupper($etiqueta) }}:</dt>
          <dd @class(['sep' => $i === 0 && ! $loop->parent->first])>@if ($valor !== null){{ $valor }}@else<span class="llenar"></span>@endif</dd>
        @endforeach
      @endforeach
      @if ($c['constancia'] === 'salario')
        <dt class="sep">SALARIO:</dt>
        <dd class="sep"><span class="llenar salario"></span></dd>
      @endif
    </dl>

    @if ($c['constancia'] === 'guarderia')
      <p class="texto">@if ($c['turno']['horario'])Su horario es de {{ $c['turno']['horario'] }}. @endif Disfrutará de su periodo de vacaciones del <span class="llenar"></span> al <span class="llenar"></span>, y se reincorpora a sus labores el <span class="llenar"></span>.</p>
    @endif

    <div class="firma">Atentamente<div class="linea"></div>{{ $firma }}</div>

    @if ($membrete)
      <div class="pie"><img src="{{ asset('assets/membrete/pie.svg') }}" alt=""><span class="dir">VISTEON CORPORATION   |  One Village Center Drive Van Buren Township, MI 48111</span><span class="web">www.visteon.com</span></div>
    @endif
  </section>
@endforeach

<script>
  // abre el cuadro de impresión en cuanto cargan las hojas
  window.addEventListener("load", () => setTimeout(() => window.print(), 300));
</script>
</body>
</html>
