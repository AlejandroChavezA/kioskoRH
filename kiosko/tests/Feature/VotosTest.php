<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\User;
use App\Models\Voto;
use App\Support\Panel;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Votar: compañero y supervisor destacado del mes, con personas reales de la plantilla */
class VotosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00');
        $this->seed(UsuarioPruebaSeeder::class);
        // otra compañera con acento en el nombre; y alguien de otra planta, que también se puede votar
        Empleado::create(['planta' => 'PRUEBA', 'numero_nomina' => '505050', 'nombre' => 'María Núñez Peña', 'puesto' => 'Inspector de calidad', 'seccion' => 'Calidad', 'clave_supervisor' => '333333', 'huella' => 'x1']);
        Empleado::create(['planta' => 'OTRA', 'numero_nomina' => '666666', 'nombre' => 'María Otra Planta', 'puesto' => 'Operador', 'huella' => 'x2']);
    }

    private function entrar(string $numero): void
    {
        $this->postJson('/kiosko/api/salir');
        $this->postJson('/kiosko/api/entrar', ['numero' => $numero, 'nss' => str_repeat($numero[0], 11)])->assertOk();
    }

    private function id(string $numero): int
    {
        return Empleado::where('numero_nomina', $numero)->value('id');
    }

    public function test_busca_por_nombre_sin_acentos_y_separa_supervisores_de_companeros(): void
    {
        $this->entrar('111111');
        $nombres = fn (string $cat, string $q) => array_column($this->getJson('/kiosko/api/votos/buscar?'.http_build_query(['categoria' => $cat, 'q' => $q]))->assertOk()->json('personas'), 'nombre');

        $this->assertSame(['María Núñez Peña'], $nombres('companero', 'maria nunez'));
        $this->assertSame(['María Núñez Peña', 'María Otra Planta'], $nombres('companero', 'MARIA'));
        $this->assertSame([], $nombres('companero', 'm'));                    // con una letra todavía no busca
        // compañeros: sin uno mismo y sin quien tiene gente a cargo
        $this->assertSame(['Caseta Prueba', 'Empleado Prueba Dos'], $nombres('companero', 'prueba'));
        // supervisores: solo quien tiene gente a cargo
        $this->assertSame(['Jefe Prueba', 'Jefe Prueba Dos'], $nombres('supervisor', 'prueba'));
        $this->assertSame([], $nombres('supervisor', 'maría'));
        // solo por nombre: el número de nómina no encuentra a nadie
        $this->assertSame([], $nombres('supervisor', '3333'));
        // de cada persona solo sale el id y el nombre
        $p = $this->getJson('/kiosko/api/votos/buscar?categoria=companero&q=nunez')->json('personas.0');
        $this->assertSame(['id', 'nombre'], array_keys($p));
    }

    public function test_un_voto_por_categoria_cada_mes(): void
    {
        $this->entrar('111111');
        $this->getJson('/kiosko/api/votos')->assertOk()->assertJson(['periodo' => '2026-12', 'votos' => ['companero' => null, 'supervisor' => null]]);

        $this->postJson('/kiosko/api/votos', ['categoria' => 'companero', 'nominado_id' => $this->id('505050')])
            ->assertCreated()->assertJson(['folio' => 'VOT-00001', 'nombre' => 'María Núñez Peña']);
        $this->postJson('/kiosko/api/votos', ['categoria' => 'companero', 'nominado_id' => $this->id('222222')])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'María Núñez Peña'));

        // reglas: no por uno mismo y cada quien en su categoría
        $this->postJson('/kiosko/api/votos', ['categoria' => 'supervisor', 'nominado_id' => $this->id('111111')])->assertStatus(422);
        $this->postJson('/kiosko/api/votos', ['categoria' => 'supervisor', 'nominado_id' => $this->id('505050')])->assertStatus(422);
        $this->postJson('/kiosko/api/votos', ['categoria' => 'supervisor', 'nominado_id' => $this->id('333333')])->assertCreated();

        $this->getJson('/kiosko/api/votos')->assertJson(['votos' => ['companero' => ['nombre' => 'María Núñez Peña'], 'supervisor' => ['nombre' => 'Jefe Prueba']]]);

        // el mes siguiente se vuelve a votar
        Carbon::setTestNow('2027-01-04 10:00');
        $this->entrar('111111');   // la sesión anterior ya caducó
        $this->postJson('/kiosko/api/votos', ['categoria' => 'companero', 'nominado_id' => $this->id('222222')])->assertCreated();
        $this->assertSame(3, Voto::where('empleado_id', $this->id('111111'))->count());
    }

    public function test_un_error_del_servidor_no_muestra_el_detalle_en_pantalla(): void
    {
        $this->entrar('111111');
        Schema::drop('votos');
        $r = $this->getJson('/kiosko/api/votos')->assertStatus(500)->assertExactJson(['message' => 'Algo falló en el servidor. Intenta de nuevo o avisa a RH.']);
        $this->assertStringNotContainsString('SQLSTATE', $r->getContent());
        // los errores esperados conservan su mensaje
        $this->postJson('/kiosko/api/votos', ['categoria' => 'otra'])->assertStatus(422)->assertJsonPath('message', 'Selecciona la categoría. (and 1 more error)');
    }

    public function test_rh_ve_los_conteos_sin_saber_quien_voto(): void
    {
        foreach (['111111', '222222'] as $n) {
            $this->entrar($n);
            $this->postJson('/kiosko/api/votos', ['categoria' => 'supervisor', 'nominado_id' => $this->id('333333')])->assertCreated();
        }
        $this->entrar('333333');
        $this->postJson('/kiosko/api/votos', ['categoria' => 'supervisor', 'nominado_id' => $this->id('444444')])->assertCreated();
        $this->postJson('/kiosko/api/salir');

        $rh = User::create(['name' => 'Laura RH', 'usuario' => 'laura', 'password' => 'secreta123', 'rol' => Panel::ADMIN_RH, 'secciones' => ['votos']]);
        $r = $this->actingAs($rh)->getJson('/admin/api/votos')->assertOk()->assertJson(['periodo' => '2026-12', 'votantes' => 3]);
        $this->assertSame([['Jefe Prueba', 2], ['Jefe Prueba Dos', 1]], array_map(fn ($p) => [$p['nombre'], $p['votos']], $r->json('categorias.supervisor.personas')));
        $this->assertStringNotContainsString('Empleado Prueba Dos', $r->getContent());   // no sale quién votó

        $sin = User::create(['name' => 'Otro', 'usuario' => 'otro', 'password' => 'secreta123', 'rol' => Panel::ADMIN_RH, 'secciones' => ['cartas']]);
        $this->actingAs($sin)->getJson('/admin/api/votos')->assertForbidden();
    }
}
