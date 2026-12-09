<?php

use App\Http\Middleware\PermisoPanel;
use App\Http\Middleware\UsuarioActivo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'permiso' => PermisoPanel::class,
            'activo' => UsuarioActivo::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Errores inesperados en la API del kiosco y del panel: la pantalla solo ve un mensaje general,
        // aunque APP_DEBUG esté encendido. El detalle (SQL, rutas, archivo) queda en storage/logs.
        $exceptions->render(function (Throwable $e, Request $request) {
            $esperado = $e instanceof HttpExceptionInterface || $e instanceof ValidationException || $e instanceof AuthenticationException
                || $e instanceof AuthorizationException || $e instanceof RecordsNotFoundException || $e instanceof TokenMismatchException
                || $e instanceof HttpResponseException;
            if ($esperado || ! $request->is('kiosko/api/*', 'admin/api/*')) {
                return null;
            }

            return response()->json(['message' => 'Algo falló en el servidor. Intenta de nuevo o avisa a RH.'], 500);
        });
    })->create();
