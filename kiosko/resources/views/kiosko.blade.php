<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="api" content="{{ url('/kiosko/api') }}">
<meta name="digitos-nomina" content="{{ config('importacion.digitos_numero_nomina') }}">
<title>Kiosko RH</title>
<link rel="stylesheet" href="{{ asset('css/kiosko.css') }}?v={{ filemtime(public_path('css/kiosko.css')) }}">
</head>
<body>
<!-- Fondo de marca: public/assets/fondo-visteon.jpg (imagen oficial, no se redibuja) -->
<div class="fondo" aria-hidden="true"></div>

<!-- Íconos y piezas reutilizables -->
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
  <defs>
    <symbol id="i-casa" viewBox="0 0 48 48"><path d="M8 22 24 9l16 13" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/><path d="M13 20v18a2 2 0 0 0 2 2h7V30h4v10h7a2 2 0 0 0 2-2V20" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/></symbol>
    <symbol id="i-salir" viewBox="0 0 48 48"><path d="M20 10h-8a3 3 0 0 0-3 3v22a3 3 0 0 0 3 3h8" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round"/><path d="M22 24h17M32 16l8 8-8 8" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    <symbol id="i-portapapeles" viewBox="0 0 48 48"><rect x="10" y="9" width="28" height="33" rx="5" fill="none" stroke="currentColor" stroke-width="4"/><path d="M18 9V7.5A2.5 2.5 0 0 1 20.5 5h7A2.5 2.5 0 0 1 30 7.5V9" fill="none" stroke="currentColor" stroke-width="4"/><path d="M17 26l5 5 9-10" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    <symbol id="i-lista" viewBox="0 0 48 48"><rect x="9" y="7" width="30" height="35" rx="6" fill="none" stroke="currentColor" stroke-width="4"/><path d="M17 18h14M17 25h14M17 32h8" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></symbol>
    <symbol id="i-enlace" viewBox="0 0 48 48"><rect x="7" y="7" width="14" height="14" rx="4" fill="none" stroke="currentColor" stroke-width="4"/><rect x="27" y="7" width="14" height="14" rx="4" fill="none" stroke="currentColor" stroke-width="4"/><rect x="7" y="27" width="14" height="14" rx="4" fill="none" stroke="currentColor" stroke-width="4"/><path d="M34 28v12M28 34h12" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></symbol>
    <symbol id="i-palomita" viewBox="0 0 48 48"><path d="m10 25 9 9 19-20" fill="none" stroke="currentColor" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    <symbol id="i-x" viewBox="0 0 48 48"><path d="m14 14 20 20M34 14 14 34" stroke="currentColor" stroke-width="4.5" stroke-linecap="round"/></symbol>
    <symbol id="i-borrar" viewBox="0 0 48 48"><path d="M17 11h21a3 3 0 0 1 3 3v20a3 3 0 0 1-3 3H17L6 24z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><path d="m22 19 10 10M32 19 22 29" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></symbol>
    <symbol id="i-izq" viewBox="0 0 48 48"><path d="M29 10 15 24l14 14" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    <symbol id="i-der" viewBox="0 0 48 48"><path d="M19 10l14 14-14 14" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    <symbol id="i-anillos" viewBox="0 0 48 48"><circle cx="18" cy="30" r="10" fill="none" stroke="currentColor" stroke-width="4"/><circle cx="30" cy="30" r="10" fill="none" stroke="currentColor" stroke-width="4"/><path d="M26 10l4-4 4 4-4 5z" fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round"/></symbol>
    <symbol id="i-vela" viewBox="0 0 48 48"><path d="M24 5c3.5 4.2 5 6.8 5 9a5 5 0 0 1-10 0c0-2.2 1.5-4.8 5-9z" fill="none" stroke="currentColor" stroke-width="3.6" stroke-linejoin="round"/><path d="M24 19v3" stroke="currentColor" stroke-width="3.6" stroke-linecap="round"/><rect x="17" y="22" width="14" height="20" rx="2.5" fill="none" stroke="currentColor" stroke-width="4"/></symbol>
    <symbol id="i-bebe" viewBox="0 0 48 48"><path d="M9 22h31c0 8-6.5 13-15.5 13S9 30 9 22z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><path d="M26 22V8c8 0 14 6 14 14" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><path d="M9 22L6 15H3" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/><circle cx="16" cy="40" r="3.5" fill="none" stroke="currentColor" stroke-width="3.4"/><circle cx="33" cy="40" r="3.5" fill="none" stroke="currentColor" stroke-width="3.4"/></symbol>
    <symbol id="i-escudo" viewBox="0 0 48 48"><path d="M24 5l15 6v11c0 10-6.4 17.3-15 21-8.6-3.7-15-11-15-21V11z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><path d="M17 24l5 5 9-10" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    <symbol id="i-credencial" viewBox="0 0 48 48"><path d="M16 4l8 9 8-9" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/><rect x="11" y="14" width="26" height="30" rx="5" fill="none" stroke="currentColor" stroke-width="4"/><circle cx="24" cy="25" r="4.5" fill="currentColor"/><path d="M18 36h12" stroke="currentColor" stroke-width="3.5" stroke-linecap="round"/></symbol>
    <symbol id="i-gafete" viewBox="0 0 48 48"><rect x="8" y="12" width="32" height="28" rx="6" fill="none" stroke="currentColor" stroke-width="4"/><path d="M19 12V7h10v5" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><circle cx="18" cy="25" r="4" fill="currentColor"/><path d="M26 23h8M26 30h8M13 34h10" stroke="currentColor" stroke-width="3.5" stroke-linecap="round"/></symbol>
    <symbol id="i-dinero" viewBox="0 0 48 48"><rect x="5" y="12" width="38" height="24" rx="6" fill="none" stroke="currentColor" stroke-width="4"/><circle cx="24" cy="24" r="5" fill="none" stroke="currentColor" stroke-width="4"/><circle cx="12" cy="24" r="2.2" fill="currentColor"/><circle cx="36" cy="24" r="2.2" fill="currentColor"/></symbol>
    <symbol id="i-info" viewBox="0 0 48 48"><circle cx="24" cy="24" r="17" fill="none" stroke="currentColor" stroke-width="4"/><path d="M24 22v11" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round"/><circle cx="24" cy="15.5" r="2.6" fill="currentColor"/></symbol>
    <symbol id="i-calendario" viewBox="0 0 48 48"><rect x="8" y="11" width="32" height="29" rx="5" fill="none" stroke="currentColor" stroke-width="3.5"/><path d="M8 20h32M17 7v8M31 7v8" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round"/><path d="M16 27h2M23 27h2M30 27h2M16 33h2M23 33h2" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round"/></symbol>
    <symbol id="i-reloj" viewBox="0 0 48 48"><circle cx="24" cy="24" r="17" fill="none" stroke="currentColor" stroke-width="4"/><path d="M24 14v11l7 4" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    <symbol id="i-sol" viewBox="0 0 48 48"><circle cx="24" cy="24" r="8" fill="none" stroke="currentColor" stroke-width="4"/><path d="M24 5v5M24 38v5M5 24h5M38 24h5M10.6 10.6l3.5 3.5M33.9 33.9l3.5 3.5M10.6 37.4l3.5-3.5M33.9 14.1l3.5-3.5" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></symbol>
    <symbol id="i-luna" viewBox="0 0 48 48"><path d="M38.5 29.5A15.5 15.5 0 0 1 18.5 9.5a15.5 15.5 0 1 0 20 20z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/></symbol>
    <symbol id="i-playera" viewBox="0 0 48 48"><path d="M17 8 6 14l4 9 5-2v19h18V21l5 2 4-9-11-6c-1 3.5-4 5.5-7 5.5S18 11.5 17 8z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/></symbol>
    <symbol id="i-chat" viewBox="0 0 48 48"><path d="M8 14a6 6 0 0 1 6-6h20a6 6 0 0 1 6 6v14a6 6 0 0 1-6 6H22l-9 7v-7.4A6 6 0 0 1 8 28z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><circle cx="17" cy="21" r="2.4" fill="currentColor"/><circle cx="24" cy="21" r="2.4" fill="currentColor"/><circle cx="31" cy="21" r="2.4" fill="currentColor"/></symbol>
    <symbol id="i-mas" viewBox="0 0 48 48"><circle cx="12" cy="24" r="4" fill="currentColor"/><circle cx="24" cy="24" r="4" fill="currentColor"/><circle cx="36" cy="24" r="4" fill="currentColor"/></symbol>
    <symbol id="i-signo-mas" viewBox="0 0 48 48"><path d="M24 12v24M12 24h24" stroke="currentColor" stroke-width="5" stroke-linecap="round"/></symbol>
    <symbol id="i-menos" viewBox="0 0 48 48"><path d="M12 24h24" stroke="currentColor" stroke-width="5" stroke-linecap="round"/></symbol>
    <symbol id="i-ojo" viewBox="0 0 48 48"><path d="M4 24s7-12 20-12 20 12 20 12-7 12-20 12S4 24 4 24z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><circle cx="24" cy="24" r="5.5" fill="currentColor"/></symbol>
    <symbol id="i-ojo-no" viewBox="0 0 48 48"><path d="M4 24s7-12 20-12 20 12 20 12-7 12-20 12S4 24 4 24z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><path d="M9 39 39 9" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></symbol>
    <symbol id="i-impresora" viewBox="0 0 48 48"><path d="M14 18V7h20v11" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><rect x="6" y="18" width="36" height="16" rx="5" fill="none" stroke="currentColor" stroke-width="4"/><rect x="14" y="28" width="20" height="13" rx="2" fill="none" stroke="currentColor" stroke-width="4"/></symbol>
    <symbol id="i-doc" viewBox="0 0 48 48"><path d="M12 6h16l9 9v24a3 3 0 0 1-3 3H12a3 3 0 0 1-3-3V9a3 3 0 0 1 3-3z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><path d="M17 24h14M17 31h10" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></symbol>
    <symbol id="i-moneda" viewBox="0 0 48 48"><circle cx="24" cy="24" r="17" fill="none" stroke="currentColor" stroke-width="4"/><path d="M29 17.5c-2-2.2-10-2.4-10 2.6 0 5.6 11 3.2 11 8.6 0 5-8.2 4.8-11 2.2M24 12v24" fill="none" stroke="currentColor" stroke-width="3.6" stroke-linecap="round"/></symbol>
    <symbol id="i-camion" viewBox="0 0 48 48"><rect x="8" y="6" width="32" height="30" rx="6" fill="none" stroke="currentColor" stroke-width="4"/><path d="M8 22h32M14 12h20" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round"/><circle cx="16" cy="29" r="2.5" fill="currentColor"/><circle cx="32" cy="29" r="2.5" fill="currentColor"/><path d="M14 36v5M34 36v5" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></symbol><symbol id="i-plato" viewBox="0 0 48 48"><circle cx="28" cy="26" r="15" fill="none" stroke="currentColor" stroke-width="4"/><circle cx="28" cy="26" r="7" fill="none" stroke="currentColor" stroke-width="3"/><path d="M6 8v32M2.5 8v8a3.5 3.5 0 0 0 7 0V8" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round"/></symbol>
    <symbol id="i-libro" viewBox="0 0 48 48"><path d="M6 10h12a6 6 0 0 1 6 6v24a5 5 0 0 0-5-5H6zM42 10H30a6 6 0 0 0-6 6v24a5 5 0 0 1 5-5h13z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/></symbol>
    <symbol id="i-birrete" viewBox="0 0 48 48"><path d="M3 18 24 9l21 9-21 9z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><path d="M12 23v9c0 3 5.5 6 12 6s12-3 12-6v-9M45 18v10" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></symbol>
    <symbol id="i-salud" viewBox="0 0 48 48"><path d="M24 41S6 30.5 6 17.5A9.5 9.5 0 0 1 24 13a9.5 9.5 0 0 1 18 4.5C42 30.5 24 41 24 41z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><path d="M12 24h7l3-5 4 10 3-5h7" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    <symbol id="i-maleta" viewBox="0 0 48 48"><rect x="5" y="15" width="38" height="26" rx="6" fill="none" stroke="currentColor" stroke-width="4"/><path d="M17 15v-4a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v4M5 26h38" fill="none" stroke="currentColor" stroke-width="4"/></symbol>
    <symbol id="i-estrella" viewBox="0 0 48 48"><path d="M24 6l5.4 11.4 12.6 1.6-9.3 8.7 2.4 12.4L24 34l-11.1 6.1 2.4-12.4L6 19l12.6-1.6z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/></symbol>
    <symbol id="i-megafono" viewBox="0 0 48 48"><path d="M8 20v8a3 3 0 0 0 3 3h5l14 9V8L16 17h-5a3 3 0 0 0-3 3z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><path d="M16 31l3 9M36 18c2.5 1.6 4 3.8 4 6s-1.5 4.4-4 6" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></symbol>
    <symbol id="persona" viewBox="0 0 100 100"><circle cx="50" cy="40" r="19" fill="#FFFFFF" opacity=".92"/><path d="M16 100c2-22 16-34 34-34s32 12 34 34z" fill="#FFFFFF" opacity=".92"/><path d="M31 37c0-14 9-22 20-22 12 0 19 8 19 19-4-5-11-8-19-8-9 0-16 4-20 11z" fill="#00293F" opacity=".55"/></symbol>
    <symbol id="esquina" viewBox="0 0 240 150" preserveAspectRatio="none"><path d="M0 0H140C196 0 186 44 240 44V150H0Z" fill="#FFFFFF"/></symbol>
  </defs>
</svg>

<div id="app">

  <!-- ===================== LOGIN ===================== -->
  <section class="screen" id="s-login" aria-label="Entrar">
    {{-- esquinas decorativas con los colores de la V de marca (en lugar de la V grande) --}}
    <svg class="login-esq arriba" viewBox="0 0 300 340" aria-hidden="true">
      <defs><linearGradient id="esq-arriba" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#C1479A"/><stop offset="1" stop-color="#704A9D"/></linearGradient></defs>
      <path d="M0 0H300C228 34 172 92 128 178C96 240 56 296 0 340Z" fill="url(#esq-arriba)" opacity=".22"/>
      <path d="M0 0H232C160 26 104 74 66 134C46 164 24 184 0 196Z" fill="url(#esq-arriba)" opacity=".9"/>
    </svg>
    <svg class="login-esq abajo" viewBox="0 0 400 380" aria-hidden="true">
      <defs><linearGradient id="esq-abajo" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stop-color="#704A9D"/><stop offset=".55" stop-color="#748CC8"/><stop offset="1" stop-color="#77C9F1"/></linearGradient></defs>
      <path d="M400 0V380H0C96 350 176 300 238 214C292 140 340 60 400 0Z" fill="url(#esq-abajo)" opacity=".24"/>
      <path d="M400 118V380H96C186 352 258 300 312 232C346 188 372 148 400 118Z" fill="url(#esq-abajo)" opacity=".92"/>
    </svg>
    <div class="login-cuerpo">
      {{-- izquierda: logo de Visteon, bienvenida y para qué sirve el kiosco (propuesta del usuario, dic. 2026) --}}
      <div class="login-bienvenida">
        {{-- logo de Visteon: recorte de la imagen oficial de fondo (no hay archivo aparte; no se redibuja ni se recolorea) --}}
        <span class="logo-visteon" role="img" aria-label="Visteon"></span>
        <div class="bienv-txt">
          <span class="bienv-raya"></span>
          <h2>Bienvenido a <span>Byte</span></h2>
          <p class="bienv-sub">Tu kiosco de Recursos Humanos</p>
          <p class="bienv-que">Vacaciones, permisos, cartas, prenómina y más, en un solo lugar.</p>
        </div>
      </div>
      {{-- derecha: una sola tarjeta con el logo de VByte, la ayuda y el teclado --}}
      <div class="login-tarjeta">
      <div class="login-texto">
        <!-- Logo oficial: coloca la versión en blanco (reversa) que entregue Comunicación en public/assets/visteon-logo.svg -->
        <img class="logo-oficial" src="{{ asset('assets/visteon-logo.svg') }}" alt="Visteon" onerror="this.remove()">
        {{-- logo del kiosco (VByte) en la tarjeta de entrada; si no carga, queda el sello de texto --}}
        <img class="logo-entrada" src="{{ asset('assets/vbyte-logo.png') }}" alt="VByte" onerror="this.hidden = true; this.nextElementSibling.hidden = false">
        <div class="marca" hidden><span class="marca-sello">RH</span><span>Kiosko RH<small>Visteon</small></span></div>
        {{-- los dos pasos: el logo arriba centrado y una sola línea de ayuda, sin título (cliente, dic. 2026) --}}
        <h1 id="login-titulo" hidden></h1>
        <p id="login-sub" hidden></p>
        <div class="login-quien" id="login-quien" hidden>
          <span class="foto"><svg viewBox="0 0 100 100"><use href="#persona"/></svg></span>
          <div><b></b><span class="num"></span></div>
        </div>
        <div class="ayuda-login" id="ayuda-login"><svg><use href="#i-info"/></svg><span id="ayuda-login-txt">Tu número de empleado aparece en tu gafete.</span></div>
      </div>
      <div class="teclado-caja">
        <p class="campo-titulo" id="campo-titulo">Número de empleado</p>
        <div class="casillas num" id="casillas"></div>
        <p class="error-txt" id="login-error" role="alert"></p>
        <div class="teclado" id="teclado-login"></div>
      </div>
      </div>
    </div>
    <div class="dock">
      <div class="dock-esq izq"><svg><use href="#esquina"/></svg></div>
      <div class="dock-centro"><div class="reloj num" data-reloj>--:--</div><div class="fecha" data-fecha></div></div>
      <div class="dock-esq der"><svg><use href="#esquina"/></svg></div>
    </div>
  </section>

  <!-- ===================== APP ===================== -->
  <section class="screen" id="s-app" aria-label="Kiosko">
    <header class="top">
      {{-- encabezado (diseño del usuario, dic. 2026), en una sola línea: el logo de VByte, junto a él el título de la pantalla
           (en Inicio el saludo) y a la derecha el botón del usuario. La fecha y la hora van abajo, en la curva del dock
           encima de la cinta, y el logo de Visteon abajo a la izquierda, encima del botón Inicio --}}
      <div class="top-marcas">
        <img class="logo-app" src="{{ asset('assets/vbyte-logo.png') }}" alt="VByte" onerror="this.remove()">
        <span class="marcas-raya" aria-hidden="true"></span>
      </div>
      <h1 class="saludo" id="titulo-vista">Buenos días<small>Selecciona una opción</small></h1>
      <div class="top-der">
        <div class="yo-hueco"><div class="yo-caja" id="yo-caja">
          <button class="yo" id="yo-btn" aria-expanded="false" aria-controls="yo-panel">
            <span class="foto"><svg viewBox="0 0 100 100"><use href="#persona"/></svg></span>
            <span><b></b><span class="num"></span></span>
            <svg class="flechita" viewBox="0 0 48 48" aria-hidden="true"><path d="M12 18l12 12 12-12" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </button>
          <div class="yo-panel" id="yo-panel">
            <div class="yo-panel-in">
              <div class="yo-datos">
                <div class="renglones" id="yo-renglones"></div>
                <button class="boton claro" data-ir="problema" data-cat="datos"><svg><use href="#i-chat"/></svg>Reportar un dato incorrecto</button>
              </div>
            </div>
          </div>
        </div></div>
      </div>
    </header>

    <main>
      <!-- Inicio: canales -->
      <div class="vista on" id="v-inicio">
        <div class="paginas" id="paginas">
        <div class="canales" aria-label="Página 1">
          <button class="canal" data-ir="permisos"><span class="insignia" id="canal-vac-ins" hidden></span><span class="canal-ic"><svg><use href="#i-sol"/></svg></span><span class="canal-nombre">Solicitar vacaciones y permisos</span><span class="canal-dato" id="canal-vac-dato"><b>12</b> días disponibles</span></button>
          <button class="canal" data-ir="recibos"><span class="canal-ic"><svg><use href="#i-dinero"/></svg></span><span class="canal-nombre">Prenómina</span><span class="canal-dato">Tu asistencia de la semana</span></button>
          <button class="canal" data-ir="cartas"><span class="canal-ic"><svg><use href="#i-doc"/></svg></span><span class="canal-nombre">Cartas y constancias</span><span class="canal-dato">Las recoges en RH</span></button>
          <button class="canal" data-ir="problema"><span class="insignia" id="canal-prob-ins">1 en revisión</span><span class="canal-ic"><svg><use href="#i-chat"/></svg></span><span class="canal-nombre">Te escuchamos</span><span class="canal-dato">Pago, checadas, transporte o comedor</span></button>
          <button class="canal" data-menu-abrir><span class="canal-ic"><svg><use href="#i-plato"/></svg></span><span class="canal-nombre">Menú</span><span class="canal-dato">Menú de la semana</span></button>
          <button class="canal" data-ir="votar"><span class="insignia" id="canal-votar-ins">Vota este mes</span><span class="canal-ic"><svg><use href="#i-estrella"/></svg></span><span class="canal-nombre">Votar</span><span class="canal-dato">Compañero y supervisor destacado</span></button>
          {{-- solo para quien tiene gente a cargo; si no, el JS lo quita y un acceso directo ocupa su lugar --}}
          <button class="canal" id="canal-equipo" data-ir="solicitudes"><span class="insignia" id="canal-equipo-ins" hidden></span><span class="canal-ic"><svg><use href="#i-lista"/></svg></span><span class="canal-nombre">Solicitudes de mi equipo</span><span class="canal-dato" id="canal-equipo-dato">Vacaciones por autorizar</span></button>
          <button class="canal" id="canal-evaluar" data-ir="evaluar"><span class="insignia" id="canal-evaluar-ins" hidden></span><span class="canal-ic"><svg><use href="#i-portapapeles"/></svg></span><span class="canal-nombre">Evaluar a mi equipo</span><span class="canal-dato" id="canal-evaluar-dato">Evaluación de desempeño</span></button>
          <button class="canal" id="canal-mi-eval" data-ir="mi-evaluacion"><span class="insignia" id="canal-mi-eval-ins" hidden>Por confirmar</span><span class="canal-ic"><svg><use href="#i-portapapeles"/></svg></span><span class="canal-nombre">Mi evaluación</span><span class="canal-dato" id="canal-mi-eval-dato">Evaluación de desempeño</span></button>
          <button class="canal" id="canal-caseta" data-ir="caseta"><span class="insignia" id="canal-caseta-ins" hidden></span><span class="canal-ic"><svg><use href="#i-escudo"/></svg></span><span class="canal-nombre">Caseta</span><span class="canal-dato">Permisos y gafetes</span></button>
          <button class="canal" data-ir="datos"><span class="canal-ic"><svg><use href="#i-gafete"/></svg></span><span class="canal-nombre">Mis datos</span><span class="canal-dato">Puesto, turno y antigüedad</span></button>
        </div>
        <!-- Las demás páginas (accesos directos) se arman desde ACCESOS -->
        </div>
        <nav class="paginador" aria-label="Más opciones">
          <button class="pag-flecha" id="pag-btn"><svg viewBox="0 0 48 48" aria-hidden="true"><path d="M12 18l12 12 12-12" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></svg><span id="pag-txt">Más opciones</span></button>
          <div class="pag-puntos" id="pag-puntos"></div>
        </nav>
      </div>

      <!-- Vacaciones -->
      <div class="vista" id="v-vacaciones"></div>

      <!-- Prenómina, cartas, te ayudamos, datos, menú, votar, solicitudes -->
      <div class="vista" id="v-gen"></div>
    </main>

    <div class="dock" style="grid-area: dock">
      <div class="dock-esq izq"><svg><use href="#esquina"/></svg>
        {{-- logo de Visteon encima de Inicio (usuario, dic. 2026), recortado de la imagen oficial (no hay archivo aparte).
             El filtro solo vuelve transparente su fondo claro (#F7F6FB, parejo alrededor del logo): no lo redibuja ni le
             cambia el color --}}
        <svg class="logo-visteon-app" viewBox="1289 383 269 69" role="img" aria-label="Visteon">
          <filter id="visteon-sin-fondo" filterUnits="userSpaceOnUse" x="1289" y="383" width="269" height="69" color-interpolation-filters="sRGB">
            <feColorMatrix type="matrix" values="1 0 0 0 0  0 1 0 0 0  0 0 1 0 0  -.7 -.7 -.7 0 2.043"/>
          </filter>
          <image href="{{ asset('assets/fondo-visteon.jpg') }}" width="1600" height="1600" filter="url(#visteon-sin-fondo)"/>
        </svg>
        <button class="redondo" id="btn-inicio"><svg><use href="#i-casa"/></svg>Inicio</button></div>
      <!-- Cinta de avisos (el reloj va arriba, en el encabezado) -->
      <div class="dock-centro cinta" id="cinta">
        <div class="cinta-ventana" aria-label="Avisos"><div class="cinta-pista" id="cinta-pista"></div></div>
      </div>
      <!-- fecha y hora al centro, en la curva del dock justo encima de la cinta -->
      <div class="dock-hora" aria-hidden="true"><svg><use href="#i-calendario"/></svg><span class="fecha" data-fecha></span><span class="hora-raya"></span><span class="reloj num" data-reloj>--:--</span></div>
      <div class="dock-esq der"><svg><use href="#esquina"/></svg>
        <!-- tiempo que le queda a la sesión, encima de Cerrar sesión -->
        <div class="sesion" aria-live="off">
          <svg viewBox="0 0 62 62" aria-hidden="true"><circle cx="31" cy="31" r="25" fill="none" stroke="#E7E9E3" stroke-width="8"/><circle id="anillo" cx="31" cy="31" r="25" fill="none" stroke="#006283" stroke-width="8" stroke-linecap="round" stroke-dasharray="157.1" stroke-dashoffset="0"/></svg>
          <span>Se cierra en</span><b class="num" id="sesion-t">2:00</b>
        </div>
        <button class="redondo salir" id="btn-salir"><svg><use href="#i-salir"/></svg>Cerrar sesión</button></div>
    </div>
  </section>
</div>

<div class="aviso" id="aviso" role="status"></div>

<!-- Cartel abierto (se abre al tocar un cartel del carrusel) -->
<div class="cartel-abierto" id="cartel-abierto" hidden role="dialog" aria-modal="true" aria-labelledby="cartel-t">
  <div class="cartel-caja">
    <div class="cartel-foto"><img id="cartel-img" alt=""></div>
    <div><h2 id="cartel-t"></h2><p id="cartel-f"></p><button class="boton" id="cartel-cerrar">Cerrar</button></div>
  </div>
</div>

<!-- Aviso al entrar: pidió cambiar un dato personal y no ha llevado el documento a RH (sale en cada inicio de sesión) -->
<div class="cartel-abierto" id="aviso-docs" hidden role="alertdialog" aria-modal="true" aria-labelledby="aviso-docs-t">
  <div class="aviso-docs-caja">
    <span class="aviso-docs-ic"><svg><use href="#i-doc"/></svg></span>
    <h2 id="aviso-docs-t">No has llevado los documentos a RH</h2>
    <div id="aviso-docs-lista"></div>
    <p id="aviso-docs-nota">Si no los llevas, no se puede actualizar tu información.</p>
    <button class="boton" id="aviso-docs-ok">Entendido</button>
  </div>
</div>

<div class="cartel-abierto" id="aviso-gafete" hidden role="alertdialog" aria-modal="true" aria-labelledby="aviso-gafete-t">
  <div class="aviso-docs-caja aviso-listo">
    <span class="aviso-docs-ic"><svg><use href="#i-credencial"/></svg></span>
    <h2 id="aviso-gafete-t">Tu gafete nuevo ya está listo</h2>
    <p class="aviso-listo-txt" id="aviso-gafete-txt">Pasa a caseta a recogerlo.</p>
    <small id="aviso-gafete-folio"></small>
    <button class="boton" id="aviso-gafete-ok">Entendido</button>
  </div>
</div>

<script src="{{ asset('js/kiosko.js') }}?v={{ filemtime(public_path('js/kiosko.js')) }}"></script>
</body>
</html>
