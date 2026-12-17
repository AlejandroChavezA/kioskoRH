<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\SolicitudDato;
use App\Models\User;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cambios de datos personales: domicilio, teléfono y número de hijos; RH los valida. */
class DatosPersonalesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 10:00:00'); // lunes
        $this->seed(UsuarioPruebaSeeder::class);
        config(['kiosko.vacaciones.festivos' => ['2026-12-09' => 'Festivo de prueba'], 'kiosko.vacaciones.bloqueados' => []]);
    }

    private function entrar(string $numero): void
    {
        $this->postJson('/kiosko/api/salir');
        $this->postJson('/kiosko/api/entrar', ['numero' => $numero, 'nss' => str_repeat($numero[0], 11)])->assertOk();
    }

    private function rh(array $secciones = ['datos']): User
    {
        return User::firstOrCreate(['usuario' => 'rh.'.implode('.', $secciones)], ['name' => 'RH', 'password' => 'secreto123', 'rol' => 'admin_rh', 'secciones' => $secciones]);
    }

    public function test_pide_el_cambio_lleva_el_documento_y_rh_lo_valida(): void
    {
        Empleado::where('numero_nomina', '111111')->update(['calle' => 'Av. Uno', 'numero_exterior' => '10', 'colonia' => 'Centro', 'codigo_postal' => '66000', 'telefono' => '8110000000']);
        $this->entrar('111111');
        $this->getJson('/kiosko/api/datos')->assertOk()
            ->assertJsonPath('actuales.domicilio', 'Av. Uno 10, Centro, C.P. 66000')->assertJsonPath('actuales.telefono', '8110000000');

        // hijos lleva acta: 3 días hábiles de su turno; el miércoles 9 es festivo → lunes 7 + mar 8, jue 10, vie 11
        $s = $this->postJson('/kiosko/api/datos', ['dato' => 'hijos', 'valor' => 2])->assertCreated()
            ->assertJson(['folio' => 'DAT-00001', 'dato_nombre' => 'Número de hijos', 'documento' => 'acta de nacimiento', 'limite' => '2026-12-11', 'vencida' => false, 'estado' => 'pendiente'])->json();
        // domicilio lleva comprobante; teléfono no lleva documento
        $this->postJson('/kiosko/api/datos', ['dato' => 'domicilio', 'valor' => '  Calle Dos   20, Mitras, C.P. 64000 '])->assertCreated()
            ->assertJson(['documento' => 'comprobante de domicilio', 'valor_nuevo' => 'Calle Dos 20, Mitras, C.P. 64000']);
        $this->postJson('/kiosko/api/datos', ['dato' => 'telefono', 'valor' => '8112345678'])->assertCreated()->assertJson(['documento' => null, 'limite' => null]);
        $this->assertSame('8110000000', SolicitudDato::where('dato', 'telefono')->value('valor_anterior'));

        // uno por dato mientras RH no lo resuelva
        $this->postJson('/kiosko/api/datos', ['dato' => 'hijos', 'valor' => 3])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'DAT-00001'));
        // nada cambia en la plantilla
        $this->assertSame('8110000000', Empleado::where('numero_nomina', '111111')->value('telefono'));

        // RH valida el acta: la persona lo ve validado
        $this->actingAs($this->rh())->getJson('/admin/api/datos')->assertOk()->assertJsonCount(3, 'solicitudes')->assertJsonPath('solicitudes.0.empleado.numero', '111111');
        $this->postJson("/admin/api/datos/{$s['id']}/validar")->assertOk();
        $this->postJson("/admin/api/datos/{$s['id']}/validar")->assertStatus(409);
        $tel = SolicitudDato::where('dato', 'telefono')->value('id');
        $this->postJson("/admin/api/datos/{$tel}/rechazar")->assertStatus(422);
        $this->postJson("/admin/api/datos/{$tel}/rechazar", ['motivo' => 'El número no responde'])->assertOk();

        $this->entrar('111111');
        $mias = collect($this->getJson('/kiosko/api/datos')->json('solicitudes'))->keyBy('dato');
        $this->assertSame('Validado por RH', $mias['hijos']['estado_nombre']);
        $this->assertSame('El número no responde', $mias['telefono']['motivo']);
        // ya validado, puede volver a pedir ese dato
        $this->postJson('/kiosko/api/datos', ['dato' => 'hijos', 'valor' => 3])->assertCreated();
    }

    public function test_se_le_recuerda_desde_que_lo_pide_hasta_que_lleva_el_documento(): void
    {
        $this->entrar('222222');
        $this->postJson('/kiosko/api/datos', ['dato' => 'hijos', 'valor' => 1])->assertCreated()->assertJson(['limite' => '2026-12-11']);
        $this->postJson('/kiosko/api/datos', ['dato' => 'telefono', 'valor' => '8112345678'])->assertCreated();

        // desde que lo pide (el teléfono no lleva documento, no cuenta)
        $this->getJson('/kiosko/api/yo')->assertJsonCount(1, 'documentos_pendientes')
            ->assertJsonPath('documentos_pendientes.0.documento', 'acta de nacimiento')->assertJsonPath('documentos_pendientes.0.limite', '2026-12-11')
            ->assertJsonPath('documentos_pendientes.0.vencida', false);

        // y sigue después del plazo, ahora como vencido
        $this->travelTo('2026-12-12 08:00:00');
        $this->entrar('222222');
        $this->getJson('/kiosko/api/yo')->assertJsonCount(1, 'documentos_pendientes')->assertJsonPath('documentos_pendientes.0.vencida', true);
        $this->getJson('/kiosko/api/datos')->assertJsonPath('solicitudes.1.vencida', true);

        // RH lo valida cuando por fin lo lleva y el recordatorio desaparece
        $this->actingAs($this->rh())->postJson('/admin/api/datos/'.SolicitudDato::where('dato', 'hijos')->value('id').'/validar')->assertOk();
        $this->entrar('222222');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('documentos_pendientes', []);
    }

    public function test_solo_domicilio_telefono_e_hijos_y_con_datos_validos(): void
    {
        $this->entrar('111111');
        $this->postJson('/kiosko/api/datos', ['dato' => 'nombre', 'valor' => 'Otro'])->assertStatus(422);
        $this->postJson('/kiosko/api/datos', ['dato' => 'telefono', 'valor' => '81-1234'])->assertStatus(422)->assertJsonPath('message', 'El teléfono debe tener 10 dígitos.');
        $this->postJson('/kiosko/api/datos', ['dato' => 'domicilio', 'valor' => 'Corto'])->assertStatus(422);
        $this->postJson('/kiosko/api/datos', ['dato' => 'hijos', 'valor' => -1])->assertStatus(422);
        $this->postJson('/kiosko/api/datos', ['dato' => 'hijos', 'valor' => 'dos'])->assertStatus(422);
    }

    public function test_el_turno_de_fin_de_semana_cuenta_sus_dias_habiles(): void
    {
        // 4to turno (viernes a domingo): pedido el lunes 7 → viernes 11, sábado 12 y domingo 13
        Empleado::where('numero_nomina', '111111')->update(['turno' => '4to turno']);
        $this->entrar('111111');
        $this->postJson('/kiosko/api/datos', ['dato' => 'domicilio', 'valor' => 'Calle Tres 30, Centro'])->assertCreated()->assertJson(['limite' => '2026-12-13']);
    }

    public function test_rh_sin_la_seccion_no_entra_y_el_kiosco_pide_sesion(): void
    {
        $this->getJson('/kiosko/api/datos')->assertStatus(401);
        $this->actingAs($this->rh(['cartas']))->getJson('/admin/api/datos')->assertStatus(403);
    }
}
