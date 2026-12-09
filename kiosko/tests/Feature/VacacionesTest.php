<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\SolicitudVacaciones;
use App\Models\User;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Usa los usuarios de prueba: 111111 (su jefe es 333333), 222222 (su jefe es 444444),
 * 333333 y 444444 con gente a cargo y sin jefe. NSS = el mismo dígito 11 veces.
 */
class VacacionesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-02 10:00:00'); // miércoles
        $this->seed(UsuarioPruebaSeeder::class);
        // calendario propio de la prueba: no depende del calendario real de cada año
        config([
            'kiosko.vacaciones.festivos' => ['2026-12-25' => 'Navidad'],
            'kiosko.vacaciones.bloqueados' => ['2026-12-28' => 'Inventario', '2026-12-29' => 'Inventario', '2026-12-30' => 'Inventario'],
        ]);
    }

    private string $nss = '';

    private function entrar(string $numero): void
    {
        $this->nss = str_repeat($numero[0], 11);
        $this->postJson('/kiosko/api/salir');
        $this->postJson('/kiosko/api/entrar', ['numero' => $numero, 'nss' => $this->nss])->assertOk();
    }

    /** Firma con el NSS de quien entró, salvo que se pase otro */
    private function pedir(string $inicio, string $fin, ?string $nss = null)
    {
        return $this->postJson('/kiosko/api/vacaciones', ['inicio' => $inicio, 'fin' => $fin, 'nss' => $nss ?? $this->nss]);
    }

    private function rh(array $secciones = ['vacaciones']): User
    {
        return User::firstOrCreate(['usuario' => 'rh.'.implode('.', $secciones)], ['name' => 'RH', 'password' => 'secreto123', 'rol' => 'admin_rh', 'secciones' => $secciones]);
    }

    public function test_recorrido_completo_empleado_jefe_directo_y_rh(): void
    {
        $this->entrar('111111');
        $this->getJson('/kiosko/api/vacaciones')->assertOk()->assertJson(['jefe' => 'Jefe Prueba', 'calendario' => ['primer_dia' => '2026-12-03']]);
        $s = $this->pedir('2026-12-07', '2026-12-12')->assertCreated()
            ->assertJson(['dias' => 5, 'estado' => 'con_jefe', 'estado_nombre' => 'Con tu jefe', 'jefe' => 'Jefe Prueba'])->json();
        $id = SolicitudVacaciones::where('folio', $s['folio'])->value('id');
        $this->assertSame('2026-12-14', SolicitudVacaciones::find($id)->regreso->format('Y-m-d')); // 1er turno: lunes a viernes; el 12 es sábado y el 13 domingo

        // RH todavía no puede aprobarla
        $this->actingAs($this->rh())->postJson("/admin/api/vacaciones/{$id}/aprobar")->assertStatus(409);

        // un salary sin gente a cargo no ve solicitudes de equipo
        $this->entrar('222222');
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertForbidden();

        // el gerente tiene gente a cargo, pero no es el jefe directo de este operador
        $this->entrar('444444');
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertOk()->assertJsonCount(0, 'pendientes');
        $this->postJson("/kiosko/api/equipo/vacaciones/{$id}/autorizar")->assertForbidden();

        // su coordinador sí la ve y la autoriza
        $this->entrar('333333');
        $this->getJson('/kiosko/api/yo')->assertJson(['por_autorizar' => 1]);
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertOk()
            ->assertJsonPath('pendientes.0.nombre', 'Empleado Prueba')->assertJsonPath('pendientes.0.dias', 5);
        $this->postJson("/kiosko/api/equipo/vacaciones/{$id}/autorizar")->assertOk()->assertJson(['estado' => 'con_rh']);
        $this->postJson("/kiosko/api/equipo/vacaciones/{$id}/autorizar")->assertStatus(409);
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertJsonCount(0, 'pendientes')->assertJsonPath('resueltas.0.estado_nombre', 'Autorizaste. En RH');

        // RH la ve y la aprueba
        $this->actingAs($this->rh())->getJson('/admin/api/vacaciones')->assertOk()
            ->assertJsonPath('solicitudes.0.estado', 'con_rh')->assertJsonPath('solicitudes.0.jefe', 'Jefe Prueba');
        $this->postJson("/admin/api/vacaciones/{$id}/aprobar")->assertOk();

        $this->entrar('111111');
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('solicitudes.0.estado_nombre', 'Aprobada')
            ->assertJsonPath('solicitudes.0.jefe', 'Jefe Prueba')->assertJsonPath('solicitudes.0.enviada', '2026-12-02')
            ->assertJsonPath('solicitudes.0.jefe_resuelto', '2026-12-02')->assertJsonPath('solicitudes.0.rh_resuelto', '2026-12-02');
    }

    public function test_el_jefe_rechaza_con_motivo_y_ya_no_llega_a_rh(): void
    {
        $this->entrar('222222');
        $this->pedir('2026-12-14', '2026-12-15')->assertCreated();
        $id = SolicitudVacaciones::value('id');

        $this->entrar('444444');
        $this->postJson("/kiosko/api/equipo/vacaciones/{$id}/rechazar")->assertStatus(422);
        $this->postJson("/kiosko/api/equipo/vacaciones/{$id}/rechazar", ['motivo' => 'Cierre de mes'])->assertOk();

        $this->entrar('222222');
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('solicitudes.0.estado_nombre', 'Rechazada por tu jefe')->assertJsonPath('solicitudes.0.motivo', 'Cierre de mes');
        $this->actingAs($this->rh())->postJson("/admin/api/vacaciones/{$id}/aprobar")->assertStatus(409);

        // como se rechazó, puede volver a pedir esas fechas
        $this->pedir('2026-12-14', '2026-12-15')->assertCreated();
    }

    public function test_sin_jefe_registrado_pasa_directo_a_rh(): void
    {
        $this->entrar('444444');
        $this->pedir('2026-12-07', '2026-12-08')->assertCreated()->assertJson(['estado' => 'con_rh', 'jefe' => null]);

        $id = SolicitudVacaciones::value('id');
        $this->actingAs($this->rh())->postJson("/admin/api/vacaciones/{$id}/rechazar")->assertStatus(422);
        $this->postJson("/admin/api/vacaciones/{$id}/rechazar", ['motivo' => 'Auditoría esa semana'])->assertOk();
        $this->assertSame('rechazada_rh', SolicitudVacaciones::find($id)->estado);
    }

    public function test_el_turno_decide_que_dias_se_descuentan(): void
    {
        Empleado::where('numero_nomina', '111111')->update(['turno' => '4to turno']);
        $this->entrar('111111');
        $this->getJson('/kiosko/api/vacaciones')->assertOk()
            ->assertJsonPath('calendario.laborables', [5, 6, 7])
            ->assertJsonPath('calendario.turno', ['nombre' => '4to turno', 'dias' => 'viernes, sábado y domingo']);
        $this->getJson('/kiosko/api/yo')->assertJsonPath('horario', '18:00 a 6:00');

        // de lunes a jueves descansa
        $this->pedir('2026-12-07', '2026-12-10')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'descanso'));
        // lunes 7 a domingo 13: solo viernes, sábado y domingo; regresa el viernes 18
        $s = $this->pedir('2026-12-07', '2026-12-13')->assertCreated()->assertJson(['dias' => 3])->json();
        $this->assertSame('2026-12-18', SolicitudVacaciones::where('folio', $s['folio'])->first()->regreso->format('Y-m-d'));
    }

    public function test_la_fila_en_una_terminal_no_agota_el_limite_de_solicitudes(): void
    {
        // muchos entrando en la misma terminal (cambio de turno): antes compartían contador con las solicitudes
        for ($i = 0; $i < 25; $i++) {
            $this->postJson('/kiosko/api/identificar', ['numero' => '222222'])->assertOk();
        }
        $this->entrar('111111');
        $this->pedir('2026-12-07', '2026-12-08')->assertCreated();

        // al pasar el límite de entrar, el mensaje sale en español
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/kiosko/api/identificar', ['numero' => '222222']);
        }
        $this->postJson('/kiosko/api/identificar', ['numero' => '222222'])
            ->assertStatus(429)->assertJsonPath('message', 'Demasiados intentos seguidos. Espera un minuto e intenta de nuevo.');
    }

    public function test_fechas_no_validas(): void
    {
        $this->entrar('111111');
        $this->pedir('2026-12-02', '2026-12-04')->assertStatus(422);  // hoy ya no se puede
        $this->pedir('2026-12-28', '2026-12-29')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'inventario'));
        $this->pedir('2026-12-06', '2026-12-06')->assertStatus(422);  // domingo
        $this->pedir('2026-12-05', '2026-12-05')->assertStatus(422);  // sábado: el 1er turno descansa
        $this->pedir('2026-12-10', '2026-12-09')->assertStatus(422);  // al revés
        $this->pedir('2027-09-01', '2027-09-02')->assertStatus(422);  // fuera del calendario

        $this->pedir('2026-12-21', '2026-12-26')->assertCreated()->assertJson(['dias' => 4]); // el 25 es festivo y el 26 sábado
        $this->pedir('2026-12-24', '2026-12-24')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Ya tienes'));
    }

    public function test_nss_incorrecto_al_firmar_bloquea_y_cierra_sesion(): void
    {
        $this->entrar('111111');
        $this->pedir('2026-12-07', '2026-12-08', '99999999999')->assertStatus(422);
        $this->pedir('2026-12-07', '2026-12-08', '99999999999')->assertStatus(422);
        $this->pedir('2026-12-07', '2026-12-08', '99999999999')->assertStatus(423);
        $this->assertGuest('kiosko');
        $this->assertSame(0, SolicitudVacaciones::count());
    }

    public function test_rh_sin_la_seccion_de_vacaciones_no_entra(): void
    {
        $this->actingAs($this->rh(['empleados', 'comunicados']))->getJson('/admin/api/vacaciones')->assertForbidden();
    }
}
