<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Entrar y salir del panel de administración con usuario y contraseña. */
class SesionPanelController extends Controller
{
    public function formulario(): View|RedirectResponse
    {
        return Auth::check() ? redirect()->route('admin') : view('admin-entrar');
    }

    public function entrar(Request $request): RedirectResponse
    {
        $datos = $request->validate(
            ['usuario' => ['required', 'string', 'max:60'], 'password' => ['required', 'string']],
            ['usuario.required' => 'Escribe tu usuario.', 'password.required' => 'Escribe tu contraseña.'],
        );
        $clave = 'panel:'.Str::lower($datos['usuario']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($clave, 5)) {
            $min = (int) ceil(RateLimiter::availableIn($clave) / 60);

            return back()->withInput($request->only('usuario'))->withErrors(['usuario' => "Demasiados intentos. Espera {$min} ".($min === 1 ? 'minuto.' : 'minutos.')]);
        }

        if (! Auth::attempt(['usuario' => $datos['usuario'], 'password' => $datos['password'], 'activo' => true])) {
            RateLimiter::hit($clave, 300);
            Bitacora::registrar('alerta', 'Intento fallido de entrar al panel', Str::limit($datos['usuario'], 60));

            return back()->withInput($request->only('usuario'))->withErrors(['usuario' => 'Usuario o contraseña incorrectos.']);
        }

        RateLimiter::clear($clave);
        $request->session()->regenerate();
        $usuario = $request->user();
        $usuario->forceFill(['ultimo_acceso' => now()])->save();
        Bitacora::registrar('acceso', 'Entró al panel', null, null, $usuario->id);

        return redirect()->intended(route('admin'));
    }

    public function salir(Request $request): RedirectResponse
    {
        if ($id = Auth::id()) {
            Bitacora::registrar('acceso', 'Salió del panel', null, null, $id);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
