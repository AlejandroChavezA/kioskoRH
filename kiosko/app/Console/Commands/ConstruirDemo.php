<?php

namespace App\Console\Commands;

use App\Http\Controllers\Admin\VacacionController;
use App\Models\PermisoEspecial;
use App\Models\Reporte;
use App\Models\ReporteGafete;
use App\Models\SolicitudCarta;
use App\Models\SolicitudDato;
use App\Models\SolicitudVacaciones;
use App\Models\Voto;
use App\Support\Cartas;
use App\Support\Evaluacion;
use App\Support\Panel;
use App\Support\Reportes;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ViewErrorBag;

/**
 * Arma la demo estática para GitHub Pages: el mismo kiosco y el mismo panel (las mismas vistas, CSS y JS),
 * pero sin servidor ni base de datos. resources/demo/demo-api.js contesta en el navegador lo que contestaría
 * el servidor y guarda los datos en localStorage de quien la abre. Solo trae a los cuatro usuarios de prueba;
 * no lee la base de datos ni la plantilla real.
 *
 *   php artisan demo:construir ../_site
 */
class ConstruirDemo extends Command
{
    protected $signature = 'demo:construir {salida : carpeta donde se escribe la demo (se vacía)}';

    protected $description = 'Arma la demo estática (kiosco y panel con datos ficticios en el navegador) para GitHub Pages';

    private const RAIZ = 'https://demo.invalid';

    /** Solo los usuarios de prueba del UsuarioPruebaSeeder (planta PRUEBA). [número, nombre, puesto, jefe, ingreso]; el saldo sale del seeder */
    private const PRUEBA = [
        ['111111', 'Empleado Prueba', 'Operador de producción', '333333', '2020-01-01'],
        ['222222', 'Empleado Prueba Dos', 'Analista administrativo', '444444', '2021-06-14'],
        ['333333', 'Jefe Prueba', 'Supervisor de producción', null, '2015-03-02'],
        ['444444', 'Jefe Prueba Dos', 'Gerente de área', null, '2012-09-17'],
        ['555555', 'Caseta Prueba', 'Guardia de caseta', '444444', '2019-04-08'],   // perfil caseta
    ];

    public function handle(): int
    {
        $salida = $this->argument('salida');
        if (! str_starts_with($salida, '/')) {
            $salida = base_path($salida);
        }
        if (File::isDirectory($salida) && ! File::exists($salida.'/.demo') && count(File::files($salida)) + count(File::directories($salida)) > 0) {
            $this->error("{$salida} ya existe y no es una demo anterior: no la vacío.");

            return self::FAILURE;
        }
        File::deleteDirectory($salida);
        File::ensureDirectoryExists($salida.'/js');
        File::put($salida.'/.demo', "Generada por php artisan demo:construir\n");

        // CSS, JS y assets tal cual (sin los banners, que están en .gitignore, ni el membrete del cliente: la demo no imprime cartas con él)
        File::copyDirectory(public_path('css'), $salida.'/css');
        foreach (['kiosko.js', 'admin.js'] as $js) {
            File::copy(public_path("js/{$js}"), "{$salida}/js/{$js}");
        }
        File::copyDirectory(public_path('assets'), $salida.'/assets');
        File::deleteDirectory($salida.'/assets/carteles/banners');
        File::deleteDirectory($salida.'/assets/membrete');
        File::copy(public_path('favicon.ico'), $salida.'/favicon.ico');
        File::copy(resource_path('demo/demo-api.js'), $salida.'/js/demo-api.js');
        File::put($salida.'/js/demo-datos.js', '/* Generado por php artisan demo:construir: datos ficticios y reglas del sistema */'."\n"
            .'window.DEMO_DATOS = '.json_encode($this->datos(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).";\n");

        $this->paginas($salida);
        $this->info("Demo lista en {$salida}");

        return self::SUCCESS;
    }

    /** Las vistas reales con rutas relativas y el servidor simulado cargado antes que la app */
    private function paginas(string $salida): void
    {
        URL::forceRootUrl(self::RAIZ);
        request()->setLaravelSession(app('session')->driver());
        $demo = '<script src="js/demo-datos.js"></script>'."\n".'<script src="js/demo-api.js"></script>'."\n";

        $kiosko = $this->relativo(view('kiosko')->render());
        File::put($salida.'/index.html', str_replace('<script src="js/kiosko.js', $demo.'<script src="js/kiosko.js', $kiosko));

        $admin = $this->relativo(view('admin', ['panel' => []])->render());
        $admin = preg_replace('#<script>window\.PANEL = .*?</script>#s', '<script>window.PANEL = DEMO.panel();</script>', $admin);
        File::put($salida.'/admin.html', str_replace('<script>window.PANEL', $demo.'<script>window.PANEL', $admin));

        $entrar = $this->relativo(view('admin-entrar', ['errors' => new ViewErrorBag])->render());
        File::put($salida.'/entrar.html', str_replace('</body>', $demo.'</body>', $entrar));

        // ventanas de impresión: el mismo estilo que las vistas Blade, el contenido lo arma demo-api.js
        foreach (['cartas' => 'cartas-imprimir', 'evaluaciones' => 'evaluacion-imprimir'] as $tipo => $vista) {
            $blade = File::get(resource_path("views/{$vista}.blade.php"));
            preg_match('#<style>.*?</style>#s', $blade, $m);
            $estilo = str_replace("{{ asset('assets/fonts/roboto-latin.woff2') }}", 'assets/fonts/roboto-latin.woff2', $m[0]);
            File::put("{$salida}/imprimir-{$tipo}.html", "<!doctype html>\n<html lang=\"es-MX\">\n<head>\n<meta charset=\"utf-8\">\n"
                ."<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n<title>Imprimir</title>\n{$estilo}\n</head>\n<body>\n"
                .$demo."<script>DEMO.imprimir(\"{$tipo}\");</script>\n</body>\n</html>\n");
        }
    }

    private function relativo(string $html): string
    {
        // forceRootUrl puede salir con http aunque la raíz diga https: se quitan las dos
        $raiz = preg_replace('#^https?://#', '', self::RAIZ);

        return preg_replace(['#"https?://'.preg_quote($raiz, '#').'/#', '#"https?://'.preg_quote($raiz, '#').'"#'], ['"', '"index.html"'], $html);
    }

    private function datos(): array
    {
        $base = config('importacion');
        $saldosConfig = $base['saldos'] + $base;

        return [
            'construida' => now()->toIso8601String(),
            // sin rutas del servidor: la demo es pública
            // ni los datos de la empresa del cliente (razón social, domicilio, registros): las cartas de la demo dicen "Visteon"
            'kiosko' => array_replace_recursive(
                Arr::except(config('kiosko'), ['prenomina.carpeta', 'evaluacion.plantilla_word', 'cartas.domicilio', 'cartas.registro_imss', 'cartas.infonavit', 'cartas.rfc']),
                ['cartas' => ['empresa' => 'Visteon']],
            ),
            'importacion' => [
                'columnas' => $base['columnas'], 'fechas' => $base['fechas'], 'obligatorias' => $base['obligatorias'],
                'encabezados' => $base['encabezados'], 'digitos_numero_nomina' => $base['digitos_numero_nomina'],
                'planta_predeterminada' => $base['planta_predeterminada'], 'umbral_faltantes' => $base['umbral_faltantes'],
                'saldos' => ['columnas' => $saldosConfig['columnas'], 'obligatorias' => $saldosConfig['obligatorias'], 'encabezados' => $saldosConfig['encabezados']],
            ],
            'datos' => ['datos' => SolicitudDato::DATOS, 'para_empleado' => SolicitudDato::PARA_EMPLEADO],
            'reportes' => ['temas' => Reportes::TEMAS, 'cuando' => Reportes::CUANDO, 'con_cuando' => Reportes::CON_CUANDO, 'con_ruta' => Reportes::CON_RUTA, 'rutas' => Reportes::RUTAS, 'para_empleado' => Reporte::PARA_EMPLEADO],
            'especiales' => ['tipos' => PermisoEspecial::TIPOS, 'familiares' => PermisoEspecial::FAMILIARES],
            'gafetes' => ['que' => ReporteGafete::QUE, 'para_empleado' => ReporteGafete::PARA_EMPLEADO],
            // números de quien tiene el perfil caseta (555555)
            'caseta' => array_map(fn ($d) => str_repeat($d, 6), UsuarioPruebaSeeder::CASETA),
            'cartas' => ['tramites' => Cartas::TRAMITES, 'constancias' => Cartas::CONSTANCIAS, 'para_empleado' => SolicitudCarta::PARA_EMPLEADO, 'turno_en_carta' => Cartas::TURNO_EN_CARTA, 'destinos' => Cartas::DESTINOS, 'escribe' => Cartas::ESCRIBE_DESTINO, 'sin_destino' => Cartas::SIN_DESTINO],
            'evaluacion' => ['formato' => Evaluacion::formato(), 'escala' => Evaluacion::ESCALA_METAS, 'conductas' => Evaluacion::CONDUCTAS],
            'vacaciones' => ['para_empleado' => SolicitudVacaciones::PARA_EMPLEADO, 'para_rh' => VacacionController::PARA_RH, 'tipos' => SolicitudVacaciones::TIPOS],
            'votos' => ['categorias' => Voto::CATEGORIAS],
            'panel' => ['roles' => Panel::ROLES, 'secciones' => Panel::SECCIONES, 'solo_super' => Panel::SOLO_SUPER],
            'empleados' => $this->prueba(),
            'saldos' => array_map(fn ($p) => ['planta' => 'PRUEBA', 'numero_nomina' => $p[0], 'saldo' => (float) UsuarioPruebaSeeder::SALDOS[$p[0][0]]], self::PRUEBA),
        ];
    }

    private function prueba(): array
    {
        $nombres = array_column(self::PRUEBA, 1, 0);

        return array_map(fn ($p) => array_merge(array_fill_keys(config('importacion.columnas'), null), [
            'planta' => 'PRUEBA', 'numero_nomina' => $p[0], 'nombre' => $p[1], 'puesto' => $p[2], 'turno' => '1er turno',
            'clave_supervisor' => $p[3], 'nombre_supervisor' => $p[3] ? $nombres[$p[3]] : null, 'fecha_ingreso' => $p[4],
            'seccion' => 'Pruebas', 'nss' => str_repeat($p[0][0], 11),   // como en el seeder: el NSS repite el dígito del número
        ]), self::PRUEBA);
    }
}
