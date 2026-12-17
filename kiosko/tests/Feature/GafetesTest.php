<?php

namespace Tests\Feature;

use App\Models\ReporteGafete;
use App\Models\User;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Te escuchamos → Gafete y acceso": el empleado reporta que lo perdió y RH hace la solicitud de pago. */
class GafetesTest extends TestCase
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

    private function rh(array $secciones = ['gafetes']): User
    {
        return User::firstOrCreate(['usuario' => 'rh.'.implode('.', $secciones)], ['name' => 'RH Gafetes', 'password' => 'secreto123', 'rol' => 'admin_rh', 'secciones' => $secciones]);
    }

    public function test_lo_reporta_y_rh_hace_la_solicitud_de_pago(): void
    {
        $this->entrar('111111');
        $this->postJson('/kiosko/api/gafetes', ['que' => 'gafete'])->assertCreated()
            ->assertJson(['folio' => 'GAF-00001', 'que' => 'gafete', 'que_nombre' => 'Gafete', 'estado' => 'pendiente', 'estado_nombre' => 'En RH']);
        // uno a la vez mientras RH no lo atiende
        $this->postJson('/kiosko/api/gafetes', ['que' => 'acceso'])->assertStatus(422)->assertJsonPath('message', 'Ya lo reportaste y RH aún no lo atiende (folio GAF-00001).');
        $this->assertDatabaseHas('bitacora', ['accion' => 'Reportó pérdida de gafete o acceso']);

        $rh = $this->rh();
        $r = $this->actingAs($rh)->getJson('/admin/api/gafetes')->assertOk()
            ->assertJsonPath('reportes.0.folio', 'GAF-00001')->assertJsonPath('reportes.0.empleado.numero', '111111')->json('reportes.0');
        $this->postJson("/admin/api/gafetes/{$r['id']}/pago-solicitado")->assertOk();
        $this->postJson("/admin/api/gafetes/{$r['id']}/pago-solicitado")->assertStatus(409);
        $this->assertSame($rh->id, ReporteGafete::value('rh_user_id'));
        $this->assertDatabaseHas('bitacora', ['accion' => 'Hizo la solicitud de pago de un gafete', 'user_id' => $rh->id]);

        // el empleado lo ve en "Mis reportes"; mientras no se lo entreguen no puede reportar otro
        $this->entrar('111111');
        $this->getJson('/kiosko/api/gafetes')->assertJsonPath('reportes.0.estado_nombre', 'Pago solicitado');
        $this->postJson('/kiosko/api/gafetes', ['que' => 'ambos'])->assertStatus(422)->assertJsonPath('message', 'Ya lo reportaste y sigue en trámite (folio GAF-00001).');
    }

    public function test_pagado_listo_en_caseta_y_entregado(): void
    {
        $this->entrar('111111');
        $id = $this->postJson('/kiosko/api/gafetes', ['que' => 'gafete'])->assertCreated()->json('id');
        $rh = $this->rh();

        // RH no puede marcarlo pagado sin la solicitud de pago; caseta no puede avisar antes de que esté pagado
        $this->actingAs($rh)->postJson("/admin/api/gafetes/{$id}/pagado")->assertStatus(409)->assertJsonPath('message', 'Primero haz la solicitud de pago.');
        $this->postJson("/admin/api/gafetes/{$id}/pago-solicitado")->assertOk();
        $this->entrar('555555');
        $this->postJson("/kiosko/api/caseta/gafetes/{$id}/listo")->assertStatus(409)->assertJsonPath('message', 'Todavía no está pagado en Laborales.');

        // Laborales: ya pagó
        $this->actingAs($rh)->postJson("/admin/api/gafetes/{$id}/pagado")->assertOk();
        $this->postJson("/admin/api/gafetes/{$id}/pagado")->assertStatus(409)->assertJsonPath('message', 'Este reporte ya se marcó como pagado.');
        $this->assertDatabaseHas('bitacora', ['accion' => 'Marcó un gafete como pagado', 'user_id' => $rh->id]);
        $this->entrar('111111');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('gafetes_listos', []);
        $this->getJson('/kiosko/api/gafetes')->assertJsonPath('reportes.0.estado_nombre', 'Pagado');

        // caseta avisa que está listo: a la persona le sale en cada inicio de sesión
        $this->entrar('555555');
        $this->postJson("/kiosko/api/caseta/gafetes/{$id}/listo")->assertOk();
        $this->postJson("/kiosko/api/caseta/gafetes/{$id}/listo")->assertStatus(409)->assertJsonPath('message', 'Ya se había avisado que está listo.');
        foreach ([1, 2] as $vez) {
            $this->entrar('111111');
            $this->getJson('/kiosko/api/yo')->assertJsonCount(1, 'gafetes_listos')
                ->assertJsonPath('gafetes_listos.0.folio', 'GAF-00001')->assertJsonPath('gafetes_listos.0.que', 'gafete');
        }
        $this->getJson('/kiosko/api/gafetes')->assertJsonPath('reportes.0.estado_nombre', 'Listo en caseta')->assertJsonPath('reportes.0.listo', now()->format('Y-m-d'));
        $this->postJson('/kiosko/api/gafetes', ['que' => 'acceso'])->assertStatus(422)->assertJsonPath('message', 'Tu reposición ya está lista: pasa a caseta por ella (folio GAF-00001).');
        $this->entrar('222222');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('gafetes_listos', []);

        // caseta lo entrega: ya no sale el aviso, en "Mis reportes" dice Entregado y puede reportar otro
        $this->entrar('555555');
        $this->postJson("/kiosko/api/caseta/gafetes/{$id}/entregado")->assertOk();
        $this->postJson("/kiosko/api/caseta/gafetes/{$id}/entregado")->assertStatus(409)->assertJsonPath('message', 'Ya se había entregado.');
        $this->assertDatabaseHas('bitacora', ['accion' => 'Caseta avisó que el gafete está listo']);
        $this->assertDatabaseHas('bitacora', ['accion' => 'Caseta entregó un gafete']);
        $this->entrar('111111');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('gafetes_listos', []);
        $this->getJson('/kiosko/api/gafetes')->assertJsonPath('reportes.0.estado', 'entregado')->assertJsonPath('reportes.0.estado_nombre', 'Entregado');
        $this->postJson('/kiosko/api/gafetes', ['que' => 'ambos'])->assertCreated()->assertJsonPath('que_nombre', 'Gafete y tarjeta de acceso');

        // RH ve quién lo avisó y quién lo entregó
        $this->actingAs($rh)->getJson('/admin/api/gafetes')->assertOk()
            ->assertJsonPath('reportes.0.estado', 'entregado')->assertJsonPath('reportes.0.listo_quien', 'Caseta Prueba')
            ->assertJsonPath('reportes.0.entregado_quien', 'Caseta Prueba')->assertJsonPath('reportes.0.pagado_quien', 'RH Gafetes');

        // a los 31 días el entregado ya no sale en sus reportes ni en el panel
        $this->travel(31)->days();
        $this->actingAs($rh)->getJson('/admin/api/gafetes')->assertJsonCount(1, 'reportes')->assertJsonPath('reportes.0.estado', 'pendiente');
    }

    public function test_cada_quien_ve_los_suyos_y_sin_permiso_no_entra(): void
    {
        $this->entrar('111111');
        $this->postJson('/kiosko/api/gafetes', ['que' => 'credencial'])->assertStatus(422)->assertJsonValidationErrors(['que' => 'Selecciona qué perdiste.']);
        $this->postJson('/kiosko/api/gafetes', ['que' => 'acceso'])->assertCreated();
        $this->entrar('222222');
        $this->getJson('/kiosko/api/gafetes')->assertOk()->assertJsonCount(0, 'reportes');

        $this->actingAs($this->rh(['datos']))->getJson('/admin/api/gafetes')->assertForbidden();
        $this->postJson('/admin/api/gafetes/'.ReporteGafete::value('id').'/pago-solicitado')->assertForbidden();
        $this->assertSame('pendiente', ReporteGafete::value('estado'));
    }

    public function test_el_kiosco_pide_sesion(): void
    {
        $this->getJson('/kiosko/api/gafetes')->assertStatus(401);
        $this->postJson('/kiosko/api/gafetes', ['que' => 'gafete'])->assertStatus(401);
    }
}
