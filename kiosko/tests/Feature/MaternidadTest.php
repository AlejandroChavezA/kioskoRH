<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Licencia de maternidad: del kiosco directo a RH, sin pasar por el jefe. */
class MaternidadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 10:00:00');
        config(['kiosko.vacaciones.festivos' => [], 'kiosko.vacaciones.bloqueados' => []]);
        $this->seed(UsuarioPruebaSeeder::class);
    }

    private function entrar(string $numero): void
    {
        $this->postJson('/kiosko/api/salir');
        $this->postJson('/kiosko/api/entrar', ['numero' => $numero, 'nss' => str_repeat($numero[0], 11)])->assertOk();
    }

    public function test_estima_84_dias_y_llega_a_rh_sin_pasar_por_el_jefe(): void
    {
        $this->entrar('111111');
        $this->getJson('/kiosko/api/maternidad')->assertOk()->assertJsonPath('abierta', null)->assertJsonPath('desde', '2026-12-14');
        $this->postJson('/kiosko/api/maternidad', ['fecha_parto' => '2026-12-13'])->assertStatus(422);
        $this->postJson('/kiosko/api/maternidad', ['fecha_parto' => '2028-01-01'])->assertStatus(422);
        // 42 días antes y 42 después: del 18 de enero al 11 de abril (domingo) son 84; regresa el lunes
        $id = $this->postJson('/kiosko/api/maternidad', ['fecha_parto' => '2027-03-01'])->assertCreated()
            ->assertJson(['folio' => 'MAT-00001', 'inicio' => '2027-01-18', 'fin' => '2027-04-11', 'regreso' => '2027-04-12', 'estado' => 'en_rh'])->json('id');
        $this->postJson('/kiosko/api/maternidad', ['fecha_parto' => '2027-03-01'])->assertStatus(422);
        $this->getJson('/kiosko/api/yo')->assertJsonPath('documentos_pendientes', []);

        $this->entrar('333333');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('por_autorizar', 0);
        $this->postJson("/kiosko/api/maternidad/{$id}/cancelar")->assertNotFound();

        // dos semanas antes del inicio se le recuerda la incapacidad
        $this->travelTo('2027-01-05 10:00:00');
        $this->entrar('111111');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('documentos_pendientes.0.documento', 'incapacidad del IMSS');

        $rh = User::where('usuario', 'rh.prueba')->first();
        $this->actingAs($rh)->getJson('/admin/api/datos')->assertJsonPath('maternidad.0.folio', 'MAT-00001');
        $this->actingAs($rh)->postJson("/admin/api/datos/maternidad/{$id}/registrar", ['inicio' => '2027-02-01', 'fin' => '2027-01-01'])->assertStatus(422);
        $this->actingAs($rh)->postJson("/admin/api/datos/maternidad/{$id}/registrar", ['inicio' => '2027-02-01', 'fin' => '2027-04-25'])->assertOk();

        $this->entrar('111111');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('documentos_pendientes', []);
        $this->getJson('/kiosko/api/maternidad')->assertJsonPath('abierta.inicio', '2027-02-01')->assertJsonPath('abierta.estado', 'registrada');
        $this->postJson("/kiosko/api/maternidad/{$id}/cancelar")->assertStatus(409);
    }

    public function test_puede_cancelar_y_volver_a_pedir(): void
    {
        $this->entrar('111111');
        $id = $this->postJson('/kiosko/api/maternidad', ['fecha_parto' => '2027-03-01'])->assertCreated()->json('id');
        $this->postJson("/kiosko/api/maternidad/{$id}/cancelar")->assertOk();
        $this->postJson('/kiosko/api/maternidad', ['fecha_parto' => '2027-03-08'])->assertCreated();
        $rh = User::where('usuario', 'rh.prueba')->first();
        $this->actingAs($rh)->postJson("/admin/api/datos/maternidad/{$id}/registrar", ['inicio' => '2027-02-01', 'fin' => '2027-04-25'])->assertStatus(409);
    }
}
