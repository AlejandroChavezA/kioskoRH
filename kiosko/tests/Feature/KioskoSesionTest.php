<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Empleado;
use App\Services\Importacion\ImportadorPlantilla;
use App\Services\Importacion\Normalizador;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KioskoSesionTest extends TestCase
{
    use RefreshDatabase;

    private function empleado(array $extra = []): Empleado
    {
        $v = array_merge(array_fill_keys(config('importacion.columnas'), null), [
            'planta' => 'PLANTA1', 'numero_nomina' => '004218', 'nombre' => 'María Hernández Ruiz',
            'fecha_ingreso' => '2023-03-14', 'nss' => '12345678901', 'puesto' => 'Operadora',
        ], $extra);

        return Empleado::create($v + ['huella' => (new Normalizador(config('importacion')))->huella($v)]);
    }

    public function test_entra_con_numero_y_nss(): void
    {
        $this->empleado();

        $this->postJson('/kiosko/api/identificar', ['numero' => '4218'])
            ->assertOk()->assertJson(['paso' => 'nss', 'nombre' => 'María']);

        $this->postJson('/kiosko/api/entrar', ['numero' => '4218', 'nss' => '12345678901'])->assertOk();
        $this->assertAuthenticated('kiosko');
        $this->getJson('/kiosko/api/yo')->assertOk()->assertJson(['nombre_corto' => 'María', 'nss' => '•••••••8901']);
        $this->assertSame(1, Bitacora::where('accion', 'Entró al kiosco')->count());

        $this->postJson('/kiosko/api/salir')->assertOk();
        $this->assertGuest('kiosko');

        // el número con ceros a la izquierda también sirve
        $this->postJson('/kiosko/api/entrar', ['numero' => '004218', 'nss' => '12345678901'])->assertOk();
        $this->assertAuthenticated('kiosko');
    }

    public function test_ya_no_existe_el_paso_de_activar_ni_el_pin(): void
    {
        $this->empleado();

        $this->postJson('/kiosko/api/activar', ['numero' => '4218', 'nss' => '12345678901'])->assertNotFound();
        $this->postJson('/kiosko/api/entrar', ['numero' => '4218', 'pin' => '2580'])->assertStatus(422);
        $this->postJson('/kiosko/api/entrar', ['numero' => '4218', 'nss' => '1234'])->assertStatus(422);
        $this->assertGuest('kiosko');
        $this->assertSame(0, Bitacora::where('tipo', 'alerta')->count()); // errores de formato no cuentan como intento
    }

    public function test_nss_incorrecto_bloquea_al_tercer_intento(): void
    {
        $e = $this->empleado();
        $datos = ['numero' => '004218', 'nss' => '99999999999'];

        $this->postJson('/kiosko/api/entrar', $datos)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'quedan 2'));
        $this->postJson('/kiosko/api/entrar', $datos)->assertStatus(422);
        $this->postJson('/kiosko/api/entrar', $datos)->assertStatus(423);

        // bloqueado: ni con el NSS correcto
        $this->postJson('/kiosko/api/entrar', ['nss' => '12345678901'] + $datos)->assertStatus(423);
        $this->postJson('/kiosko/api/identificar', ['numero' => '004218'])->assertStatus(423);
        $this->assertGuest('kiosko');
        $this->assertSame(3, Bitacora::where('tipo', 'alerta')->where('empleado_id', $e->id)->count());

        // pasado el bloqueo, ya puede
        $this->travel(6)->minutes();
        $this->postJson('/kiosko/api/entrar', ['nss' => '12345678901'] + $datos)->assertOk();
        $this->assertSame(0, $e->acceso()->first()->intentos_fallidos);
    }

    public function test_empleado_sin_nss_en_la_plantilla_no_entra(): void
    {
        $this->empleado(['nss' => null]);

        $this->postJson('/kiosko/api/identificar', ['numero' => '4218'])->assertForbidden()
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'seguro social'));
        $this->postJson('/kiosko/api/entrar', ['numero' => '4218', 'nss' => '00000000000'])->assertForbidden();
        $this->assertGuest('kiosko');
    }

    public function test_numero_desconocido_y_empleado_que_no_vino_en_la_carga(): void
    {
        $this->postJson('/kiosko/api/identificar', ['numero' => '777'])->assertNotFound();

        $this->empleado(['numero_nomina' => '005000']);
        Empleado::where('numero_nomina', '005000')->update(['no_vino_en_carga_id' => null]);
        \DB::table('importaciones')->insert(['id' => 1, 'archivo' => 'x.csv', 'estado' => 'publicada', 'created_at' => now(), 'updated_at' => now()]);
        Empleado::where('numero_nomina', '005000')->update(['no_vino_en_carga_id' => 1]);

        $this->postJson('/kiosko/api/identificar', ['numero' => '5000'])->assertForbidden();
    }

    public function test_sesion_se_cierra_por_inactividad(): void
    {
        $this->seed(UsuarioPruebaSeeder::class);
        $this->postJson('/kiosko/api/entrar', ['numero' => '111111', 'nss' => '11111111111'])->assertOk();
        $this->getJson('/kiosko/api/yo')->assertOk();

        $this->travel(2)->minutes();
        $this->postJson('/kiosko/api/sigo')->assertOk(); // sigue tocando la pantalla

        $this->travel(4)->minutes();
        $this->getJson('/kiosko/api/yo')->assertUnauthorized();
        $this->assertGuest('kiosko');
    }

    public function test_usuario_de_prueba_entra_con_puros_unos_y_no_lo_toca_la_importacion(): void
    {
        $this->seed(UsuarioPruebaSeeder::class);

        $this->postJson('/kiosko/api/identificar', ['numero' => '111111'])->assertJson(['paso' => 'nss', 'nombre' => 'Empleado']);
        $this->postJson('/kiosko/api/entrar', ['numero' => '111111', 'nss' => '11111111111'])->assertOk();

        $ruta = tempnam(sys_get_temp_dir(), 'p').'.csv';
        file_put_contents($ruta, "NúmeroNom,Nombre,Ingreso\n101,Ana Ruiz,15/03/2019\n");
        $imp = app(ImportadorPlantilla::class)->cargar($ruta);
        unlink($ruta);
        $this->assertSame(0, $imp->faltantes);
    }

    public function test_usuarios_de_prueba_con_y_sin_gente_a_cargo(): void
    {
        $this->seed(UsuarioPruebaSeeder::class);

        // 444444 tiene a 222222 y a 555555 (el de caseta); solo 555555 tiene el perfil caseta
        foreach (['111111' => 0, '222222' => 0, '333333' => 1, '444444' => 2, '555555' => 0] as $numero => $aCargo) {
            $numero = (string) $numero;
            $this->postJson('/kiosko/api/entrar', ['numero' => $numero, 'nss' => str_repeat($numero[0], 11)])->assertOk();
            $this->getJson('/kiosko/api/yo')->assertOk()->assertJson(['a_cargo' => $aCargo, 'caseta' => $numero === '555555'])->assertJsonMissingPath('tipo');
            $this->postJson('/kiosko/api/salir')->assertOk();
        }
    }

    public function test_el_seeder_de_prueba_no_corre_en_produccion(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(\RuntimeException::class);
        (new UsuarioPruebaSeeder)->run();
    }
}
