<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\SolicitudCarta;
use App\Models\User;
use App\Support\Panel;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cartas: el empleado las pide en el kiosco y RH las imprime por tandas */
class CartasTest extends TestCase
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

    private function rh(array $secciones = ['cartas']): User
    {
        return User::create(['name' => 'Laura RH', 'usuario' => 'laura'.count($secciones), 'password' => 'secreta123', 'rol' => Panel::ADMIN_RH, 'secciones' => $secciones]);
    }

    public function test_el_empleado_pide_su_carta_y_rh_la_imprime(): void
    {
        $this->entrar('111111');
        $c = $this->postJson('/kiosko/api/cartas', ['tramite' => 'visa'])->assertCreated()
            ->assertJson(['folio' => 'CAR-00001', 'carta' => 'Carta para VISA', 'estado' => 'por_imprimir', 'estado_nombre' => 'En RH, por imprimir'])->json();
        $this->assertSame('salario', SolicitudCarta::first()->constancia);

        // la misma carta no se repite mientras siga en la lista de RH; otra distinta sí
        $this->postJson('/kiosko/api/cartas', ['tramite' => 'visa'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'CAR-00001'));
        $this->postJson('/kiosko/api/cartas', ['tramite' => 'fonacot'])->assertCreated();
        $this->postJson('/kiosko/api/cartas', ['tramite' => 'pasaporte'])->assertStatus(422);
        $this->getJson('/kiosko/api/cartas')->assertOk()->assertJsonCount(2, 'cartas');

        // RH ve la lista y abre la ventana de impresión con las dos
        $this->postJson('/kiosko/api/salir');
        $rh = $this->rh();
        $lista = $this->actingAs($rh)->getJson('/admin/api/cartas')->assertOk()->json('cartas');
        $this->assertSame(['CAR-00001', 'CAR-00002'], array_column($lista, 'folio'));
        $ids = array_column($lista, 'id');
        $this->get('/admin/cartas/imprimir?ids='.implode(',', $ids))->assertOk()
            ->assertSee('Empleado Prueba')->assertSee('Constancia con salario')->assertSee('Constancia laboral')
            ->assertSee('para su trámite de VISA')->assertSee('para su trámite ante Fonacot');

        // al confirmar que salieron bien, quedan impresas y el empleado las ve listas para recoger
        $this->postJson('/admin/api/cartas/impresas', ['ids' => $ids])->assertOk()->assertJson(['impresas' => 2]);
        $this->postJson('/admin/api/cartas/impresas', ['ids' => $ids])->assertOk()->assertJson(['impresas' => 0]);
        $this->assertSame(2, SolicitudCarta::where('estado', 'impresa')->where('impresa_por', $rh->id)->count());
        $this->assertDatabaseHas('bitacora', ['accion' => 'Imprimió cartas', 'user_id' => $rh->id]);

        $this->entrar('111111');
        $this->getJson('/kiosko/api/cartas')->assertJsonPath('cartas.0.estado_nombre', 'Lista para recoger en RH');
        // ya impresa, se puede volver a pedir
        $this->postJson('/kiosko/api/cartas', ['tramite' => 'visa'])->assertCreated();
        $this->assertSame($c['folio'], 'CAR-00001');
    }

    public function test_la_carta_de_guarderia_lleva_el_turno_y_el_horario(): void
    {
        Empleado::where('numero_nomina', '111111')->update(['turno' => '2do turno']);
        $this->entrar('111111');
        $this->postJson('/kiosko/api/cartas', ['tramite' => 'vac-guarderia'])->assertCreated();
        $id = SolicitudCarta::value('id');

        $this->actingAs($this->rh())->get("/admin/cartas/imprimir?ids={$id}")->assertOk()
            ->assertSee('Constancia de vacaciones para guardería')->assertSee('2do turno, de lunes a viernes, en horario de 15:30 a 24:00');
    }

    public function test_cada_quien_ve_solo_sus_cartas_y_sin_permiso_no_se_imprimen(): void
    {
        $this->entrar('111111');
        $this->postJson('/kiosko/api/cartas', ['tramite' => 'imss'])->assertCreated();
        $this->entrar('222222');
        $this->getJson('/kiosko/api/cartas')->assertOk()->assertJsonCount(0, 'cartas');

        $this->postJson('/kiosko/api/salir');
        $sinPermiso = $this->rh(['vacaciones']);
        $this->actingAs($sinPermiso)->getJson('/admin/api/cartas')->assertForbidden();
        $this->get('/admin/cartas/imprimir?ids='.SolicitudCarta::value('id'))->assertForbidden();
        $this->postJson('/admin/api/cartas/impresas', ['ids' => [SolicitudCarta::value('id')]])->assertForbidden();
        $this->assertSame('por_imprimir', SolicitudCarta::value('estado'));
    }

    public function test_sin_sesion_del_kiosco_no_se_piden_cartas(): void
    {
        $this->postJson('/kiosko/api/cartas', ['tramite' => 'imss'])->assertUnauthorized();
        $this->assertSame(0, SolicitudCarta::count());
    }
}
