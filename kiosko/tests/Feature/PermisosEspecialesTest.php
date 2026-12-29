<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\PermisoEspecial;
use App\Models\User;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Permisos por matrimonio y fallecimiento: los aprueba el jefe y el acta se lleva a RH. */
class PermisosEspecialesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 10:00:00');   // lunes
        config(['kiosko.vacaciones.festivos' => ['2026-12-16' => 'Festivo de prueba'], 'kiosko.vacaciones.bloqueados' => []]);
        $this->seed(UsuarioPruebaSeeder::class);
    }

    private function entrar(string $numero): void
    {
        $this->postJson('/kiosko/api/salir');
        $this->postJson('/kiosko/api/entrar', ['numero' => $numero, 'nss' => str_repeat($numero[0], 11)])->assertOk();
    }

    private function pedir(array $datos)
    {
        return $this->postJson('/kiosko/api/especiales', $datos);
    }

    public function test_dias_que_se_pueden_elegir(): void
    {
        $this->entrar('111111');
        $o = $this->getJson('/kiosko/api/especiales')->assertOk()->assertJsonPath('jefe', 'Jefe Prueba')->json('opciones');

        $this->assertSame(['2026-12-14', '2026-12-15', '2026-12-17'], array_slice(array_column($o['matrimonio'], 'fecha'), 0, 3));
        $this->assertSame('2026-12-07', $o['fallecimiento'][0]['fecha']);   // hasta 7 días atrás
        $this->pedir(['tipo' => 'matrimonio', 'fecha' => '2026-12-11'])->assertStatus(422);
        $this->pedir(['tipo' => 'matrimonio', 'fecha' => '2026-12-19'])->assertStatus(422);   // sábado
        $this->pedir(['tipo' => 'fallecimiento', 'fecha' => '2026-12-14'])->assertStatus(422)->assertJsonPath('message', 'Elige quién falleció.');
        $this->pedir(['tipo' => 'fallecimiento', 'fecha' => '2026-12-14', 'familiar' => 'Primo'])->assertStatus(422);
        $this->assertSame(0, PermisoEspecial::count());
    }

    public function test_los_dias_salen_de_la_configuracion(): void
    {
        config(['kiosko.permisos_especiales.matrimonio.dias' => 3]);
        $this->entrar('111111');
        // salta el festivo del miércoles
        $this->pedir(['tipo' => 'matrimonio', 'fecha' => '2026-12-15'])->assertCreated()->assertJsonPath('fechas', ['2026-12-15', '2026-12-17', '2026-12-18'])->assertJsonPath('limite', '2026-12-23');
    }

    public function test_del_empleado_al_jefe_y_a_rh(): void
    {
        $this->entrar('111111');
        $id = $this->pedir(['tipo' => 'matrimonio', 'fecha' => '2026-12-17'])->assertCreated()
            ->assertJson(['folio' => 'ESP-00001', 'estado' => 'con_jefe', 'jefe' => 'Jefe Prueba', 'documento' => 'acta de matrimonio', 'limite' => '2026-12-22', 'familiar' => null])->json('id');
        $this->pedir(['tipo' => 'fallecimiento', 'fecha' => '2026-12-17', 'familiar' => 'Papá o mamá'])->assertStatus(422);   // ese día ya está

        $this->getJson('/kiosko/api/equipo/especiales')->assertForbidden();
        $this->entrar('444444');
        $this->postJson("/kiosko/api/equipo/especiales/{$id}/autorizar")->assertForbidden();
        $this->entrar('333333');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('por_autorizar', 1);
        $this->getJson('/kiosko/api/equipo/especiales')->assertJsonPath('pendientes.0.nombre', 'Empleado Prueba');
        $this->postJson("/kiosko/api/equipo/especiales/{$id}/autorizar")->assertOk();
        $this->postJson("/kiosko/api/equipo/especiales/{$id}/rechazar", ['motivo' => 'x'])->assertStatus(409);

        // el acta no se pide antes del día del permiso
        $this->entrar('111111');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('documentos_pendientes', []);
        $this->travelTo('2026-12-23 10:00:00');
        $this->entrar('111111');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('documentos_pendientes.0.documento', 'acta de matrimonio')->assertJsonPath('documentos_pendientes.0.vencida', true);

        $rh = User::where('usuario', 'rh.prueba')->first();
        $this->actingAs($rh)->getJson('/admin/api/datos')->assertJsonPath('actas.0.folio', 'ESP-00001')->assertJsonPath('actas.0.vencida', true);
        $this->actingAs($rh)->postJson("/admin/api/datos/permisos/{$id}/acta")->assertOk();
        $this->actingAs($rh)->postJson("/admin/api/datos/permisos/{$id}/acta")->assertStatus(409);
        $this->entrar('111111');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('documentos_pendientes', []);
    }

    public function test_fallecimiento_rechazado_libera_el_dia_y_no_pide_acta(): void
    {
        $this->entrar('111111');
        $id = $this->pedir(['tipo' => 'fallecimiento', 'fecha' => '2026-12-11', 'familiar' => 'Hermano o hermana'])->assertCreated()->assertJsonPath('familiar', 'Hermano o hermana')->json('id');
        $this->entrar('333333');
        $this->postJson("/kiosko/api/equipo/especiales/{$id}/rechazar")->assertStatus(422);
        $this->postJson("/kiosko/api/equipo/especiales/{$id}/rechazar", ['motivo' => 'Lo platicamos en persona'])->assertOk();
        $this->entrar('111111');
        $this->getJson('/kiosko/api/especiales')->assertJsonPath('permisos.0.jefe_motivo', 'Lo platicamos en persona');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('documentos_pendientes', []);
        $this->pedir(['tipo' => 'fallecimiento', 'fecha' => '2026-12-11', 'familiar' => 'Hermano o hermana'])->assertCreated();
    }

    public function test_no_se_encima_con_vacaciones_y_sin_jefe_va_a_rh(): void
    {
        $this->entrar('111111');
        $this->pedir(['tipo' => 'matrimonio', 'fecha' => '2026-12-17'])->assertCreated();
        $this->postJson('/kiosko/api/vacaciones', ['fechas' => ['2026-12-17', '2026-12-18'], 'nss' => '11111111111'])->assertStatus(422)->assertJsonPath('message', 'Ya tienes un permiso en esas fechas (folio ESP-00001).');
        $this->postJson('/kiosko/api/vacaciones', ['fechas' => ['2026-12-18'], 'nss' => '11111111111'])->assertCreated();
        $this->pedir(['tipo' => 'matrimonio', 'fecha' => '2026-12-18'])->assertStatus(422);

        Empleado::where('numero_nomina', '111111')->update(['clave_supervisor' => null]);
        $this->entrar('111111');
        $this->pedir(['tipo' => 'matrimonio', 'fecha' => '2026-12-21'])->assertStatus(422)->assertJsonPath('message', 'No encontramos a tu jefe en la plantilla. Pide este permiso en RH.');
    }
}
