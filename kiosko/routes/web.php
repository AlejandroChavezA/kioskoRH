<?php

use App\Http\Controllers\Admin\CartaController;
use App\Http\Controllers\Admin\CasetaController;
use App\Http\Controllers\Admin\DatoController;
use App\Http\Controllers\Admin\EmpleadoController;
use App\Http\Controllers\Admin\EquipoController;
use App\Http\Controllers\Admin\EvaluacionController;
use App\Http\Controllers\Admin\GafeteController;
use App\Http\Controllers\Admin\ImportacionController;
use App\Http\Controllers\Admin\ReporteController;
use App\Http\Controllers\Admin\SesionPanelController;
use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\Admin\VacacionController;
use App\Http\Controllers\Admin\VotoController;
use App\Http\Controllers\Kiosko\CartasController;
use App\Http\Controllers\Kiosko\CasetaController as KioskoCaseta;
use App\Http\Controllers\Kiosko\DatosController;
use App\Http\Controllers\Kiosko\EvaluacionesController;
use App\Http\Controllers\Kiosko\GafetesController;
use App\Http\Controllers\Kiosko\MaternidadController;
use App\Http\Controllers\Kiosko\PermisosController;
use App\Http\Controllers\Kiosko\PermisosEspecialesController;
use App\Http\Controllers\Kiosko\PrenominaController;
use App\Http\Controllers\Kiosko\ReportesController;
use App\Http\Controllers\Kiosko\SesionController;
use App\Http\Controllers\Kiosko\VacacionesController;
use App\Http\Controllers\Kiosko\VotosController;
use App\Http\Middleware\KioskoAutenticado;
use Illuminate\Support\Facades\Route;

// ---------- Kiosco ----------
Route::view('/', 'kiosko')->name('kiosko');

// API del kiosco. Entrar: número de nómina + número de seguro social.
Route::prefix('kiosko/api')->name('kiosko.api.')->group(function () {
    Route::middleware('throttle:kiosko-entrar')->group(function () {
        Route::post('identificar', [SesionController::class, 'identificar'])->name('identificar');
        Route::post('entrar', [SesionController::class, 'entrar'])->name('entrar');
    });
    Route::post('salir', [SesionController::class, 'salir'])->name('salir');

    Route::middleware(KioskoAutenticado::class)->group(function () {
        Route::get('yo', [SesionController::class, 'yo'])->name('yo');
        Route::post('sigo', [SesionController::class, 'sigo'])->name('sigo');

        Route::get('vacaciones', [VacacionesController::class, 'index'])->name('vacaciones');
        Route::post('vacaciones', [VacacionesController::class, 'store'])->middleware('throttle:kiosko-solicitar')->name('vacaciones.solicitar');
        Route::post('vacaciones/{solicitud}/cancelar', [VacacionesController::class, 'cancelar'])->name('vacaciones.cancelar');
        Route::get('cartas', [CartasController::class, 'index'])->name('cartas');
        Route::post('cartas', [CartasController::class, 'store'])->middleware('throttle:kiosko-solicitar')->name('cartas.pedir');
        // prenómina semanal: se lee del PDF que deja nómina en la carpeta; solo sus días
        Route::get('prenomina', [PrenominaController::class, 'index'])->name('prenomina');
        // cambios de datos personales (domicilio, teléfono, hijos): los valida RH
        Route::get('datos', [DatosController::class, 'index'])->name('datos');
        Route::post('datos', [DatosController::class, 'store'])->middleware('throttle:kiosko-solicitar')->name('datos.pedir');
        // gafete o tarjeta de acceso perdidos: RH hace la solicitud de pago y caseta lo ve
        Route::get('gafetes', [GafetesController::class, 'index'])->name('gafetes');
        // perfil caseta: solo consulta (el controlador revisa que la persona sea de caseta)
        Route::get('caseta', [KioskoCaseta::class, 'index'])->name('caseta');
        Route::post('caseta/gafetes/{reporte}/listo', [KioskoCaseta::class, 'listo'])->middleware('throttle:kiosko-solicitar')->name('caseta.listo');
        Route::post('caseta/gafetes/{reporte}/entregado', [KioskoCaseta::class, 'entregado'])->middleware('throttle:kiosko-solicitar')->name('caseta.entregado');
        Route::post('gafetes', [GafetesController::class, 'store'])->middleware('throttle:kiosko-solicitar')->name('gafetes.reportar');
        Route::get('votos', [VotosController::class, 'index'])->name('votos');
        Route::get('votos/buscar', [VotosController::class, 'buscar'])->middleware('throttle:kiosko-buscar')->name('votos.buscar');
        Route::post('votos', [VotosController::class, 'store'])->middleware('throttle:kiosko-solicitar')->name('votos.votar');
        // evaluación de desempeño: el jefe evalúa a su gente; el empleado la lee y la confirma
        Route::get('evaluaciones/equipo', [EvaluacionesController::class, 'equipo'])->name('evaluaciones.equipo');
        Route::get('evaluaciones/equipo/{empleado}', [EvaluacionesController::class, 'ver'])->name('evaluaciones.ver');
        Route::put('evaluaciones/equipo/{empleado}', [EvaluacionesController::class, 'guardar'])->name('evaluaciones.guardar');
        Route::post('evaluaciones/equipo/{empleado}/enviar', [EvaluacionesController::class, 'enviar'])->middleware('throttle:kiosko-solicitar')->name('evaluaciones.enviar');
        Route::get('evaluaciones/mia', [EvaluacionesController::class, 'mia'])->name('evaluaciones.mia');
        Route::post('evaluaciones/mia/confirmar', [EvaluacionesController::class, 'confirmar'])->middleware('throttle:kiosko-solicitar')->name('evaluaciones.confirmar');
        // permisos por horas: llegar tarde o salir temprano; los aprueba el jefe directo
        Route::get('permisos', [PermisosController::class, 'index'])->name('permisos');
        Route::post('permisos', [PermisosController::class, 'store'])->middleware('throttle:kiosko-solicitar')->name('permisos.crear');

        // permisos especiales: matrimonio y fallecimiento; los aprueba el jefe directo y el acta va a RH
        Route::get('especiales', [PermisosEspecialesController::class, 'index'])->name('especiales');
        Route::post('especiales', [PermisosEspecialesController::class, 'store'])->middleware('throttle:kiosko-solicitar')->name('especiales.crear');

        // Te escuchamos: reportes que RH contesta por escrito
        Route::get('reportes', [ReportesController::class, 'index'])->name('reportes');
        Route::post('reportes', [ReportesController::class, 'store'])->middleware('throttle:kiosko-solicitar')->name('reportes.crear');
        Route::post('reportes/{reporte}/leido', [ReportesController::class, 'leido'])->name('reportes.leido');

        // licencia de maternidad: va directo a RH, sin aprobación del jefe
        Route::get('maternidad', [MaternidadController::class, 'index'])->name('maternidad');
        Route::post('maternidad', [MaternidadController::class, 'store'])->middleware('throttle:kiosko-solicitar')->name('maternidad.crear');
        Route::post('maternidad/{licencia}/cancelar', [MaternidadController::class, 'cancelar'])->middleware('throttle:kiosko-solicitar')->name('maternidad.cancelar');

        // jefe directo: solicitudes de su equipo
        Route::get('equipo/especiales', [PermisosEspecialesController::class, 'equipo'])->name('equipo.especiales');
        Route::post('equipo/especiales/{permiso}/autorizar', [PermisosEspecialesController::class, 'autorizar'])->name('equipo.especiales.autorizar');
        Route::post('equipo/especiales/{permiso}/rechazar', [PermisosEspecialesController::class, 'rechazar'])->name('equipo.especiales.rechazar');
        Route::get('equipo/permisos', [PermisosController::class, 'equipo'])->name('equipo.permisos');
        Route::post('equipo/permisos/{permiso}/autorizar', [PermisosController::class, 'autorizar'])->name('equipo.permisos.autorizar');
        Route::post('equipo/permisos/{permiso}/rechazar', [PermisosController::class, 'rechazar'])->name('equipo.permisos.rechazar');
        Route::get('equipo/vacaciones', [VacacionesController::class, 'equipo'])->name('equipo.vacaciones');
        Route::post('equipo/vacaciones/{solicitud}/autorizar', [VacacionesController::class, 'autorizar'])->name('equipo.vacaciones.autorizar');
        Route::post('equipo/vacaciones/{solicitud}/rechazar', [VacacionesController::class, 'rechazar'])->name('equipo.vacaciones.rechazar');
    });
});

// ---------- Panel de administración (usuario y contraseña) ----------
Route::get('admin/entrar', [SesionPanelController::class, 'formulario'])->name('login');
Route::post('admin/entrar', [SesionPanelController::class, 'entrar'])->middleware('throttle:panel-entrar')->name('admin.entrar');
Route::post('admin/salir', [SesionPanelController::class, 'salir'])->name('admin.salir');

Route::middleware(['auth', 'activo'])->group(function () {
    Route::get('admin', fn () => view('admin', ['panel' => auth()->user()->paraPanel()]))->name('admin');
    // ventana de impresión de cartas (se arma al momento, no se guarda)
    Route::get('admin/cartas/imprimir', [CartaController::class, 'imprimir'])->middleware('permiso:cartas')->name('admin.cartas.imprimir');
    Route::get('admin/evaluaciones/imprimir', [EvaluacionController::class, 'imprimir'])->middleware('permiso:evaluaciones')->name('admin.evaluaciones.imprimir');
    Route::get('admin/evaluaciones/word', [EvaluacionController::class, 'word'])->middleware('permiso:evaluaciones')->name('admin.evaluaciones.word');

    Route::prefix('admin/api')->name('admin.api.')->group(function () {
        Route::middleware('permiso:empleados')->group(function () {
            Route::get('empleados', [EmpleadoController::class, 'index'])->name('empleados');
            Route::get('empleados/{empleado}', [EmpleadoController::class, 'show'])->name('empleados.ver');
        });

        Route::middleware('permiso:integraciones')->group(function () {
            Route::get('importaciones', [ImportacionController::class, 'index'])->name('importaciones');
            Route::post('importaciones', [ImportacionController::class, 'store'])->name('importaciones.cargar');
            Route::get('importaciones/{importacion}', [ImportacionController::class, 'show'])->name('importaciones.ver');
            Route::post('importaciones/{importacion}/publicar', [ImportacionController::class, 'publicar'])->name('importaciones.publicar');
            Route::post('importaciones/{importacion}/descartar', [ImportacionController::class, 'descartar'])->name('importaciones.descartar');
        });

        Route::middleware('permiso:vacaciones')->group(function () {
            Route::get('vacaciones', [VacacionController::class, 'index'])->name('vacaciones');
            Route::post('vacaciones/{solicitud}/aprobar', [VacacionController::class, 'aprobar'])->name('vacaciones.aprobar');
            Route::post('vacaciones/{solicitud}/rechazar', [VacacionController::class, 'rechazar'])->name('vacaciones.rechazar');
        });

        Route::middleware('permiso:cartas')->group(function () {
            Route::get('cartas', [CartaController::class, 'index'])->name('cartas');
            Route::post('cartas/impresas', [CartaController::class, 'impresas'])->name('cartas.impresas');
            Route::post('cartas/{carta}/dirigida', [CartaController::class, 'dirigir'])->name('cartas.dirigida');
        });

        Route::middleware('permiso:datos')->group(function () {
            Route::get('datos', [DatoController::class, 'index'])->name('datos');
            Route::post('datos/{solicitud}/validar', [DatoController::class, 'validar'])->name('datos.validar');
            Route::post('datos/{solicitud}/rechazar', [DatoController::class, 'rechazar'])->name('datos.rechazar');
            Route::post('datos/permisos/{permiso}/acta', [DatoController::class, 'acta'])->name('datos.acta');
            Route::post('datos/maternidad/{licencia}/registrar', [DatoController::class, 'maternidad'])->name('datos.maternidad');
        });

        Route::middleware('permiso:reportes')->group(function () {
            Route::get('reportes', [ReporteController::class, 'index'])->name('reportes');
            Route::post('reportes/{reporte}/responder', [ReporteController::class, 'responder'])->name('reportes.responder');
            Route::post('reportes/{reporte}/resolver', [ReporteController::class, 'resolver'])->name('reportes.resolver');
        });

        Route::middleware('permiso:gafetes')->group(function () {
            Route::get('gafetes', [GafeteController::class, 'index'])->name('gafetes');
            Route::post('gafetes/{reporte}/pago-solicitado', [GafeteController::class, 'pagoSolicitado'])->name('gafetes.pago');
            Route::post('gafetes/{reporte}/pagado', [GafeteController::class, 'pagado'])->name('gafetes.pagado');
        });

        Route::get('votos', [VotoController::class, 'index'])->middleware('permiso:votos')->name('votos');

        Route::middleware('permiso:evaluaciones')->group(function () {
            Route::get('evaluaciones', [EvaluacionController::class, 'index'])->name('evaluaciones');
            Route::post('evaluaciones/impresas', [EvaluacionController::class, 'impresas'])->name('evaluaciones.impresas');
        });

        Route::middleware('permiso:caseta')->group(function () {
            Route::get('caseta', [CasetaController::class, 'index'])->name('caseta');
            Route::post('caseta', [CasetaController::class, 'store'])->name('caseta.agregar');
            Route::delete('caseta/{caseta}', [CasetaController::class, 'destroy'])->name('caseta.quitar');
        });

        Route::middleware('permiso:usuarios')->group(function () {
            Route::get('usuarios', [UsuarioController::class, 'index'])->name('usuarios');
            Route::post('usuarios', [UsuarioController::class, 'store'])->name('usuarios.crear');
            Route::patch('usuarios/{usuario}', [UsuarioController::class, 'update'])->name('usuarios.cambiar');
        });

        Route::get('equipos', [EquipoController::class, 'index'])->middleware('permiso:equipos')->name('equipos');
    });
});
