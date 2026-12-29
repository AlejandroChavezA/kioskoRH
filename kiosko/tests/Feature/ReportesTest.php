<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Te escuchamos: el empleado reporta, RH contesta en el panel y el empleado lo lee en el kiosco. */
class ReportesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UsuarioPruebaSeeder::class);
    }

    private function entrar(string $numero): void
    {
        $this->postJson('/kiosko/api/salir');
        $this->postJson('/kiosko/api/entrar', ['numero' => $numero, 'nss' => str_repeat($numero[0], 11)])->assertOk();
    }

    public function test_cada_tema_pide_lo_suyo(): void
    {
        $this->entrar('111111');
        $pedir = fn (array $d) => $this->postJson('/kiosko/api/reportes', $d);
        $pedir(['tema' => 'pago', 'motivo' => 'Pago incompleto'])->assertStatus(422)->assertJsonPath('message', 'Selecciona cuándo ocurrió.');
        $pedir(['tema' => 'pago', 'motivo' => 'Queja', 'cuando' => 'Pago actual'])->assertStatus(422);
        $pedir(['tema' => 'transporte', 'motivo' => 'El camión no pasó'])->assertStatus(422)->assertJsonPath('message', 'Selecciona tu ruta.');
        $pedir(['tema' => 'quejas', 'motivo' => 'Queja', 'comentario' => '   '])->assertStatus(422)->assertJsonPath('message', 'Cuéntanos qué pasó.');
        $pedir(['tema' => 'datos', 'motivo' => 'Queja'])->assertStatus(422);
        $this->assertDatabaseCount('reportes', 0);

        $pedir(['tema' => 'pago', 'motivo' => 'Pago incompleto', 'cuando' => 'Pago actual', 'comentario' => 'Faltan dos horas'])->assertCreated()->assertJsonPath('folio', 'TKT-00001');
        $pedir(['tema' => 'transporte', 'motivo' => 'El camión no pasó', 'ruta' => 'Ruta 2 · Sur'])->assertCreated()->assertJsonPath('folio', 'TKT-00002');
        $pedir(['tema' => 'comedor', 'motivo' => 'Calidad de la comida'])->assertCreated()->assertJsonPath('folio', 'TKT-00003');
        $this->getJson('/kiosko/api/reportes')->assertJsonPath('reportes.0.folio', 'TKT-00003')->assertJsonCount(3, 'reportes');
    }

    public function test_rh_contesta_y_el_empleado_lo_lee(): void
    {
        $this->entrar('111111');
        $id = $this->postJson('/kiosko/api/reportes', ['tema' => 'quejas', 'motivo' => 'Queja', 'comentario' => 'Texto privado'])->assertCreated()->json('id');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('reportes_abiertos', 1)->assertJsonPath('reportes_sin_leer', 0);
        $this->assertDatabaseMissing('bitacora', ['detalle' => 'Texto privado']);

        $rh = User::where('usuario', 'rh.prueba')->first();
        $this->actingAs($rh)->getJson('/admin/api/reportes')->assertJsonPath('reportes.0.comentario', 'Texto privado')
            ->assertJsonPath('reportes.0.empleado.numero', '111111')->assertJsonPath('por_tema', [['Quejas y sugerencias', 1]]);
        $this->actingAs($rh)->postJson("/admin/api/reportes/{$id}/responder", ['texto' => ''])->assertStatus(422);
        $this->actingAs($rh)->postJson("/admin/api/reportes/{$id}/responder", ['texto' => 'Ya lo estamos viendo'])->assertOk();

        // otra persona no lo ve ni lo puede marcar
        $this->entrar('222222');
        $this->getJson('/kiosko/api/reportes')->assertJsonPath('reportes', []);
        $this->postJson("/kiosko/api/reportes/{$id}/leido")->assertNotFound();

        $this->entrar('111111');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('reportes_sin_leer', 1);
        $this->getJson('/kiosko/api/reportes')->assertJsonPath('reportes.0.estado', 'proceso')->assertJsonPath('reportes.0.respuestas.0.texto', 'Ya lo estamos viendo')->assertJsonPath('reportes.0.respuestas.0.de', 'Admin RH Prueba');
        $this->postJson("/kiosko/api/reportes/{$id}/leido")->assertOk();
        $this->getJson('/kiosko/api/yo')->assertJsonPath('reportes_sin_leer', 0);

        $this->actingAs($rh)->postJson("/admin/api/reportes/{$id}/resolver")->assertOk();
        $this->actingAs($rh)->postJson("/admin/api/reportes/{$id}/responder", ['texto' => 'x'])->assertStatus(409);
        $this->entrar('111111');
        $this->getJson('/kiosko/api/reportes')->assertJsonPath('reportes.0.estado_nombre', 'Resuelto');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('reportes_abiertos', 0);
    }

    public function test_sin_permiso_no_se_ven(): void
    {
        $u = User::where('usuario', 'rh.prueba')->first();
        $u->forceFill(['secciones' => ['cartas']])->save();
        $this->actingAs($u)->getJson('/admin/api/reportes')->assertForbidden();
    }
}
