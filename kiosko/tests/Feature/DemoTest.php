<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DemoTest extends TestCase
{
    public function test_arma_la_demo_estatica_solo_con_los_usuarios_de_prueba(): void
    {
        $salida = storage_path('framework/testing/demo-'.uniqid());

        try {
            $this->artisan('demo:construir', ['salida' => $salida])->assertSuccessful();

            foreach (['index.html', 'admin.html', 'entrar.html', 'imprimir-cartas.html', 'imprimir-evaluaciones.html', 'js/kiosko.js', 'js/admin.js', 'js/demo-api.js', 'js/demo-datos.js', 'css/kiosko.css'] as $f) {
                $this->assertFileExists("{$salida}/{$f}");
            }
            // rutas relativas y el servidor simulado cargado antes que la app
            $kiosko = File::get("{$salida}/index.html");
            $this->assertStringContainsString('<meta name="api" content="kiosko/api">', $kiosko);
            $this->assertLessThan(strpos($kiosko, 'js/kiosko.js'), strpos($kiosko, 'js/demo-api.js'));
            $this->assertStringContainsString('window.PANEL = DEMO.panel();', File::get("{$salida}/admin.html"));
            foreach (File::allFiles($salida) as $archivo) {
                if (in_array($archivo->getExtension(), ['html', 'js'], true)) {
                    $this->assertStringNotContainsString('demo.invalid', $archivo->getContents(), $archivo->getFilename());
                }
            }
            // sin los banners reales del cliente
            $this->assertDirectoryDoesNotExist("{$salida}/assets/carteles/banners");

            // solo los cuatro de prueba, con el NSS que repite su dígito
            $js = File::get("{$salida}/js/demo-datos.js");
            $datos = json_decode(substr($js, strpos($js, '{'), strrpos($js, '}') - strpos($js, '{') + 1), true);
            $this->assertSame(['111111', '222222', '333333', '444444', '555555'], array_column($datos['empleados'], 'numero_nomina'));
            $this->assertSame(['11111111111', '22222222222', '33333333333', '44444444444', '55555555555'], array_column($datos['empleados'], 'nss'));
            $this->assertSame(['PRUEBA'], array_values(array_unique(array_column($datos['empleados'], 'planta'))));

            // no vacía una carpeta que no sea una demo anterior
            $otra = storage_path('framework/testing/otra-'.uniqid());
            File::ensureDirectoryExists($otra);
            File::put("{$otra}/importante.txt", 'x');
            $this->artisan('demo:construir', ['salida' => $otra])->assertFailed();
            $this->assertFileExists("{$otra}/importante.txt");
            File::deleteDirectory($otra);
        } finally {
            File::deleteDirectory($salida);
        }
    }
}
