<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\PersonalCaseta;
use App\Models\ReporteGafete;
use App\Models\User;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Perfil caseta: lo da el super admin; en el kiosco ve, solo para consultar, los gafetes perdidos. */
class CasetaTest extends TestCase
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

    public function test_caseta_ve_los_gafetes_perdidos_y_nada_mas(): void
    {
        // uno de hace 20 días que sigue en trámite: sí sale (la persona sigue sin gafete)
        $this->travel(-20)->days();
        $this->entrar('222222');
        $this->postJson('/kiosko/api/gafetes', ['que' => 'gafete'])->assertCreated();
        $this->travelBack();

        $this->entrar('111111');
        $id = $this->postJson('/kiosko/api/gafetes', ['que' => 'acceso'])->assertCreated()->json('id');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('caseta', false);
        $this->getJson('/kiosko/api/caseta')->assertForbidden();
        $this->postJson("/kiosko/api/caseta/gafetes/{$id}/entregado")->assertForbidden();

        // uno entregado hace 20 días: ya no sale (los entregados se ven 15 días)
        $jefe = Empleado::where('numero_nomina', '333333')->value('id');
        ReporteGafete::create(['empleado_id' => $jefe, 'que' => 'ambos', 'estado' => 'entregado'])->forceFill(['entregado_en' => now()->subDays(20)])->save();

        $this->entrar('555555');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('caseta', true);
        $r = $this->getJson('/kiosko/api/caseta')->assertOk()
            ->assertJsonPath('dias_entregados', 15)
            ->assertJsonCount(2, 'gafetes')
            ->assertJsonPath('gafetes.0.que_nombre', 'Tarjeta de acceso')
            ->assertJsonPath('gafetes.0.estado', 'pendiente')
            ->assertJsonPath('gafetes.0.empleado', ['numero' => '111111', 'nombre' => 'Empleado Prueba', 'puesto' => 'Operador de producción', 'seccion' => 'Pruebas', 'turno' => '1er turno'])
            ->assertJsonPath('gafetes.1.empleado.numero', '222222');
        $this->assertStringNotContainsString('11111111111', $r->getContent(), 'sin NSS');
    }

    public function test_si_llega_antes_del_aviso_se_entrega_igual(): void
    {
        $this->entrar('111111');
        $id = $this->postJson('/kiosko/api/gafetes', ['que' => 'gafete'])->assertCreated()->json('id');
        ReporteGafete::whereKey($id)->update(['estado' => 'pagado', 'pagado_en' => now()]);

        $this->entrar('555555');
        $this->postJson("/kiosko/api/caseta/gafetes/{$id}/entregado")->assertOk();
        $this->getJson('/kiosko/api/caseta')->assertJsonPath('gafetes.0.estado', 'entregado')->assertJsonPath('gafetes.0.entregado_quien', 'Caseta Prueba')->assertJsonPath('gafetes.0.listo', null);
        $this->postJson("/kiosko/api/caseta/gafetes/{$id}/listo")->assertStatus(409);
    }

    public function test_el_super_admin_da_y_quita_el_perfil(): void
    {
        $super = User::where('usuario', 'prueba')->first();
        $this->actingAs($super)->getJson('/admin/api/caseta')->assertOk()->assertJsonPath('personal.0.numero', '555555');
        $this->postJson('/admin/api/caseta', ['numero' => '222222'])->assertCreated();
        $this->postJson('/admin/api/caseta', ['numero' => '222222'])->assertStatus(422)->assertJsonPath('message', 'Empleado Prueba Dos ya tiene el perfil caseta.');
        $this->postJson('/admin/api/caseta', ['numero' => '123'])->assertStatus(422)->assertJsonPath('message', 'No hay un empleado activo con ese número en la plantilla.');
        $this->assertDatabaseHas('bitacora', ['accion' => 'Dio el perfil caseta', 'user_id' => $super->id]);

        $this->entrar('222222');
        $this->getJson('/kiosko/api/caseta')->assertOk();

        $id = PersonalCaseta::whereHas('empleado', fn ($q) => $q->where('numero_nomina', '222222'))->value('id');
        $this->actingAs($super)->deleteJson("/admin/api/caseta/{$id}")->assertOk();
        $this->assertDatabaseHas('bitacora', ['accion' => 'Quitó el perfil caseta']);
        $this->getJson('/kiosko/api/caseta')->assertForbidden();
    }

    public function test_rh_no_puede_dar_el_perfil_aunque_tenga_la_seccion(): void
    {
        $rh = User::create(['usuario' => 'rh.caseta', 'name' => 'RH', 'password' => 'secreto123', 'rol' => 'admin_rh', 'secciones' => ['caseta', 'gafetes']]);
        $this->actingAs($rh)->getJson('/admin/api/caseta')->assertForbidden();
        $this->postJson('/admin/api/caseta', ['numero' => '111111'])->assertForbidden();
        $this->assertSame(1, PersonalCaseta::count());
        $this->assertSame(0, ReporteGafete::count());
    }
}
