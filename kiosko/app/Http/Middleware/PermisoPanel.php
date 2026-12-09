<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Uso: ->middleware('permiso:empleados'). El super admin ve todo; un Admin RH solo lo que se le asignó. */
class PermisoPanel
{
    public function handle(Request $request, Closure $next, string $seccion): Response
    {
        $usuario = $request->user();
        abort_unless($usuario && $usuario->activo && $usuario->puedeVer($seccion), 403, 'No tienes permiso para esta sección.');

        return $next($request);
    }
}
