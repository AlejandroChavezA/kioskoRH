<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Si al usuario le quitaron el acceso mientras tenía la sesión abierta, lo saca. */
class UsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->activo) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Tu acceso al panel fue desactivado.'], 401)
                : redirect()->route('login')->withErrors(['usuario' => 'Tu acceso al panel fue desactivado.']);
        }

        return $next($request);
    }
}
