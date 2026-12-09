<?php

namespace App\Http\Middleware;

use App\Models\Bitacora;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige sesión de operador en el kiosco y la cierra si pasó el tiempo sin actividad.
 * El kiosco avisa al servidor (ruta "sigo") mientras la persona sigue tocando la pantalla.
 */
class KioskoAutenticado
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('kiosko');
        if (! $guard->check()) {
            return response()->json(['message' => 'Inicia sesión.'], 401);
        }

        // un minuto de margen sobre la cuenta regresiva de la pantalla
        $limite = (config('kiosko.sesion_minutos') + 1) * 60;
        if (now()->timestamp - (int) $request->session()->get('kiosko_actividad', 0) > $limite) {
            Bitacora::registrar('acceso', 'Sesión cerrada por inactividad', null, $guard->id());
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['message' => 'La sesión se cerró por inactividad.', 'csrf' => csrf_token()], 401);
        }
        $request->session()->put('kiosko_actividad', now()->timestamp);

        return $next($request);
    }
}
