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
  .hoja { width: 21.59cm; min-height: 27.94cm; margin: 24px auto; padding: 2.5cm 2.4cm; background: #fff; box-shadow: 0 4px 18px rgba(0,41,63,.12); display: flex; flex-direction: column; font-size: 12pt; line-height: 1.6; }
  .cab { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #006283; padding-bottom: 10px; margin-bottom: 1.4cm; }
  .empresa { font-size: 18pt; font-weight: 700; color: #00293F; }
  .folio { font-size: 9pt; color: #5A6B75; text-align: right; }
  .fecha { text-align: right; margin-bottom: 1cm; }
  h1 { font-size: 14pt; text-align: center; text-transform: uppercase; letter-spacing: .04em; margin-bottom: .8cm; }
  .saludo { font-weight: 700; margin-bottom: .5cm; }
  .hoja p + p { margin-top: .45cm; }
  .llenar { display: inline-block; min-width: 4.5cm; border-bottom: 1px solid #00293F; }
  .firma { margin-top: auto; padding-top: 2cm; text-align: center; }
  .firma .linea { width: 7cm; margin: 0 auto 6px; border-top: 1px solid #00293F; }
  @page { size: letter; margin: 0; }
  @media print {
    body { background: #fff; }
    .barra { display: none; }
    .hoja { margin: 0; box-shadow: none; page-break-after: always; break-after: page; }
    .hoja:last-child { page-break-after: auto; break-after: auto; }
  }
</style>
</head>
<body>
<div class="barra">
  <p><b>{{ $cartas->count() }} {{ $cartas->count() === 1 ? 'carta' : 'cartas' }}, una por hoja.</b> Formato provisional hasta recibir la plantilla de cada carta.
    Las cartas con salario llevan el salario en blanco: el sistema todavía no tiene ese dato. Al terminar, regresa al panel y confirma que salieron bien.</p>
  <button class="prim" onclick="window.print()">Imprimir</button>
  <button onclick="window.close()">Cerrar</button>
</div>

@foreach ($cartas as $c)
  @php
    $e = $c['e'];
    $quien = match (strtoupper((string) $e->genero)) { 'F' => 'la interesada', 'M' => 'el interesado', default => 'la persona interesada' };
    // párrafo principal: solo lo que trae la plantilla (sin NSS, ingreso, puesto o área se omite esa parte)
    $hace = 'Por medio de la presente se hace constar que <b>'.e($e->nombre).'</b>, con número de empleado '.e($e->numero_nomina)
        .($e->nss ? ' y número de seguro social '.e($e->nss) : '')
        .', labora en '.e($empresa)
        .($c['ingreso'] ? ' desde el '.e($c['ingreso']) : '')
        .($e->puesto ? ', con el puesto de '.e($e->puesto) : '')
        .($e->seccion ? ' en el área de '.e($e->seccion) : '').'.';
  @endphp
  <section class="hoja">
    <div class="cab"><span class="empresa">{{ $empresa }}</span><span class="folio">Folio {{ $c['folio'] }}<br>No. de empleado {{ $e->numero_nomina }}</span></div>
    <p class="fecha">{{ $hoy }}</p>
    <h1>{{ $c['titulo'] }}</h1>
    <p class="saludo">A quien corresponda:</p>
    <p>{!! $hace !!}</p>
    @if ($c['constancia'] === 'salario')
      <p>Percibe un salario diario de $<span class="llenar"></span> (<span class="llenar"></span> pesos M.N.).</p>
    @elseif ($c['constancia'] === 'guarderia')
      @if ($c['turno']['nombre'])
        <p>Su turno es el {{ $c['turno']['nombre'] }}, de {{ $c['turno']['dias_texto'] }}, en horario de {{ $c['turno']['horario'] }}.</p>
      @endif
      <p>Disfrutará de su periodo de vacaciones del <span class="llenar"></span> al <span class="llenar"></span>, y se reincorpora a sus labores el <span class="llenar"></span>.</p>
    @endif
    <p>Se extiende la presente a solicitud de {{ $quien }}, {{ $c['para'] }}.</p>
    <div class="firma"><div class="linea"></div>{{ $firma }}<br>{{ $empresa }}</div>
  </section>
@endforeach

<script>
  // abre el cuadro de impresión en cuanto cargan las hojas
  window.addEventListener("load", () => setTimeout(() => window.print(), 300));
</script>
</body>
</html>
