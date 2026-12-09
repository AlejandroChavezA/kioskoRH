<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\User;
use App\Services\Importacion\Normalizador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelAccesoTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol, array $secciones = [], string $usuario = 'u1'): User
    {
        return User::create(['name' => 'Persona Prueba', 'usuario' => $usuario, 'password' => 'secreta123', 'rol' => $rol, 'secciones' => $secciones]);
    }

    private function empleado(string $num, array $extra = []): Empleado
    {
        $v = array_merge(array_fill_keys(config('importacion.columnas'), null), ['planta' => 'PLANTA1', 'numero_nomina' => $num, 'nombre' => "Empleado {$num}"], $extra);

        return Empleado::create($v + ['huella' => (new Normalizador(config('importacion')))->huella($v)]);
    }

    public function test_sin_sesion_el_panel_manda_a_entrar_y_la_api_responde_401(): void
    {
        $this->get('/admin')->assertRedirect('/admin/entrar');
        $this->getJson('/admin/api/empleados')->assertUnauthorized();
    }

    public function test_entrar_con_usuario_y_contrasena(): void
    {
        $this->usuario('super_admin');
        $this->post('/admin/entrar', ['usuario' => 'u1', 'password' => 'mal'])->assertSessionHasErrors('usuario');
        $this->assertGuest();

        $this->post('/admin/entrar', ['usuario' => 'u1', 'password' => 'secreta123'])->assertRedirect('/admin');
        $this->assertAuthenticated();
        $this->get('/admin')->assertOk()->assertSee('"rol":"super_admin"', false);
    }

    public function test_usuario_desactivado_no_entra(): void
    {
        $this->usuario('admin_rh')->update(['activo' => false]);
        $this->post('/admin/entrar', ['usuario' => 'u1', 'password' => 'secreta123'])->assertSessionHasErrors('usuario');
        $this->assertGuest();
    }

    public function test_admin_rh_solo_ve_las_secciones_asignadas(): void
    {
        $this->actingAs($this->usuario('admin_rh', ['empleados']));
        $this->getJson('/admin/api/empleados')->assertOk();
        $this->getJson('/admin/api/importaciones')->assertForbidden();
        $this->getJson('/admin/api/usuarios')->assertForbidden();
        $this->getJson('/admin/api/equipos')->assertForbidden();
    }

    public function test_super_admin_crea_admin_rh_con_secciones(): void
    {
        $this->actingAs($super = $this->usuario('super_admin', [], 'jefe'));

        $this->postJson('/admin/api/usuarios', ['nombre' => 'Laura M', 'usuario' => 'lmendez', 'password' => 'otra12345', 'rol' => 'admin_rh', 'secciones' => ['vacaciones', 'usuarios', 'xyz']])
            ->assertCreated()->assertJson(['secciones' => ['vacaciones']]); // usuarios y xyz no se pueden asignar

        $nuevo = User::where('usuario', 'lmendez')->first();
        $this->patchJson("/admin/api/usuarios/{$nuevo->id}", ['secciones' => ['vacaciones', 'empleados']])->assertOk();
        $this->assertSame(['vacaciones', 'empleados'], $nuevo->fresh()->secciones);

        // no puede quitarse a sí mismo el acceso
        $this->patchJson("/admin/api/usuarios/{$super->id}", ['activo' => false])->assertStatus(422);
        $this->patchJson("/admin/api/usuarios/{$super->id}", ['rol' => 'admin_rh'])->assertStatus(422);
    }

    public function test_jefes_y_equipos_salen_de_clave_supervisor(): void
    {
        $this->actingAs($this->usuario('super_admin'));
        $this->empleado('000001', ['clave_supervisor' => '000009']);
        $this->empleado('000002', ['clave_supervisor' => '000009']);
        $this->empleado('000009', ['clave_supervisor' => '000010']);
        $this->empleado('000010');
        $this->empleado('000003', ['clave_supervisor' => '999999']); // clave que no es de nadie

        $d = $this->getJson('/admin/api/equipos')->assertOk()->json();
        $this->assertSame([5, 2, 3, 1, 1], [$d['total'], $d['con_gente'], $d['sin_gente'], $d['sin_supervisor'], $d['supervisor_no_encontrado']]);
        $this->assertSame(2, collect($d['jefes'])->firstWhere('numero', '000009')['a_cargo']);
        $this->assertSame('999999', $d['claves_no_encontradas'][0]['clave']);

        $emp = collect($this->getJson('/admin/api/empleados')->json('empleados'));
        $this->assertSame(2, $emp->firstWhere('datos.numero_nomina', '000009')['a_cargo']);
        $this->assertSame(0, $emp->firstWhere('datos.numero_nomina', '000001')['a_cargo']);
    }

    public function test_el_super_admin_activa_vacaciones_a_un_admin_rh_y_ya_puede_entrar(): void
    {
        $super = $this->usuario('super_admin');
        $rh = User::create(['name' => 'RH Uno', 'usuario' => 'rh.uno', 'password' => 'secreto123', 'rol' => 'admin_rh', 'secciones' => ['empleados']]);

        $this->actingAs($rh)->getJson('/admin/api/vacaciones')->assertForbidden();

        $this->actingAs($super)->patchJson("/admin/api/usuarios/{$rh->id}", ['secciones' => ['empleados', 'vacaciones']])
            ->assertOk()->assertJsonPath('secciones', ['vacaciones', 'empleados']);

        $this->actingAs($rh->fresh())->getJson('/admin/api/vacaciones')->assertOk();
        $this->actingAs($rh->fresh())->getJson('/admin/api/usuarios')->assertForbidden(); // usuarios sigue siendo solo del super admin
    }
}
