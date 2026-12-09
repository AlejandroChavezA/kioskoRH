<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Entrar · Kiosko RH Admin</title>
<link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
<style>
  .entrar-fondo { min-height: 100vh; display: grid; place-items: center; padding: 24px 16px;
    background: linear-gradient(135deg, #001D3A 0%, #00718B 100%); }
  .entrar-caja { width: min(400px, 100%); background: var(--panel); border-radius: 22px; padding: 32px 28px; display: grid; gap: 22px;
    box-shadow: 0 24px 60px rgba(0, 29, 58, .35); }
  .entrar-caja .marca { padding: 0; color: var(--tinta); }
  .entrar-caja .sello { background: var(--navy); color: #fff; }
  .entrar-caja h1 { font-size: 22px; }
  .entrar-caja p.sub { color: var(--suave); font-size: 14px; margin-top: 4px; }
  .entrar-caja .boton { width: 100%; min-height: 46px; font-size: 15px; }
  .entrar-error { color: #A8322E; background: var(--alto-claro); border-radius: 12px; padding: 10px 12px; font-size: 14px; }
</style>
</head>
<body>
<main class="entrar-fondo">
  <form class="entrar-caja" method="POST" action="{{ route('admin.entrar') }}">
    @csrf
    <div class="marca"><span class="sello">RH</span><span>Kiosko RH<small style="color:var(--suave)">Visteon, administración</small></span></div>
    <div>
      <h1>Entra al panel</h1>
      <p class="sub">Con el usuario y la contraseña que te dio el administrador.</p>
    </div>
    @if ($errors->any())
      <div class="entrar-error" role="alert">{{ $errors->first() }}</div>
    @endif
    <div class="form">
      <div class="campo"><label for="usuario">Usuario</label>
        <input id="usuario" name="usuario" value="{{ old('usuario') }}" autocomplete="username" autocapitalize="off" spellcheck="false" required autofocus></div>
      <div class="campo"><label for="password">Contraseña</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required></div>
    </div>
    <button class="boton" type="submit">Entrar</button>
  </form>
</main>
</body>
</html>
