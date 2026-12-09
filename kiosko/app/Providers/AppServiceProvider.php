<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Límites por minuto. Cada uno lleva su propio contador: con "throttle:N,1" todos compartían
        // el mismo por equipo, y en un kiosco con fila los intentos de entrar agotaban el de vacaciones.
        $kiosco = fn () => response()->json(['message' => 'Demasiados intentos seguidos. Espera un minuto e intenta de nuevo.'], 429);

        // entrar al kiosco: por terminal (el bloqueo por empleado tras varios NSS incorrectos va aparte)
        RateLimiter::for('kiosko-entrar', fn (Request $r) => Limit::perMinute(30)->by('kiosko-entrar|'.$r->ip())->response($kiosco));

        // enviar solicitudes: por empleado, para que la fila en una terminal no le cuente a quien sigue
        RateLimiter::for('kiosko-solicitar', fn (Request $r) => Limit::perMinute(20)
            ->by('kiosko-solicitar|'.($r->user('kiosko')?->getAuthIdentifier() ?? $r->ip()))->response($kiosco));

        // buscar personas para votar: se consulta letra por letra mientras escribe
        RateLimiter::for('kiosko-buscar', fn (Request $r) => Limit::perMinute(120)
            ->by('kiosko-buscar|'.($r->user('kiosko')?->getAuthIdentifier() ?? $r->ip()))->response($kiosco));

        RateLimiter::for('panel-entrar', fn (Request $r) => Limit::perMinute(20)->by('panel-entrar|'.$r->ip())
            ->response(fn () => back()->withInput($r->only('usuario'))->withErrors(['usuario' => 'Demasiados intentos. Espera un minuto.'])));
    }
}
