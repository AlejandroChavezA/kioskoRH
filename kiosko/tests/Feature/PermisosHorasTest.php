<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Services\PermisosHoras;
use Carbon\CarbonImmutable;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Permisos por horas: llegar tarde o salir temprano. Los pide el empleado y los aprueba su jefe; caseta ve los de hoy. */
class PermisosHorasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 10:00:00');   // lunes; los de prueba son de 1er turno, 6:00 a 15:00
        config(['kiosko.vacaciones.festivos' => ['2026-12-16' => 'Festivo de prueba']]);
        $this->seed(UsuarioPruebaSeeder::class);
    }

    private function entrar(string $numero): void
    {
        $this->postJson('/kiosko/api/salir');
        $this->postJson('/kiosko/api/entrar', ['numero' => $numero, 'nss' => str_repeat($numero[0], 11)])->assertOk();
    }

    public function test_dias_y_horas_salen_de_su_horario(): void
    {
        $this->entrar('111111');
        $o = $this->getJson('/kiosko/api/permisos')->assertOk()
            ->assertJsonPath('horario', '6:00 a 15:00')->assertJsonPath('jefe', 'Jefe Prueba')
            ->assertJsonPath('motivos', ['Cita médica', 'Trámite personal', 'Asunto familiar', 'Otro motivo'])
            ->json('opciones');

        // llegar tarde: hoy ya pasó su entrada (10:00), el miércoles es festivo y no trabaja fin de semana
        $this->assertSame(['2026-12-15', '2026-12-17', '2026-12-18', '2026-12-21', '2026-12-22'], array_slice(array_column($o['llegar_tarde'], 'fecha'), 0, 5));
        $this->assertSame(['6:30', '7:00', '7:30', '8:00', '8:30', '9:00', '9:30', '10:00'], array_column($o['llegar_tarde'][0]['horas'], 'hora'));
        $this->assertSame([30, 60, 90, 120, 150, 180, 210, 240], array_column($o['llegar_tarde'][0]['horas'], 'minutos'));
        // salir temprano: hoy sí, con las horas que aún no pasan
        $this->assertSame('2026-12-14', $o['salir_temprano'][0]['fecha']);
        $this->assertSame(['14:30', '14:00', '13:30', '13:00', '12:30', '12:00', '11:30', '11:00'], array_column($o['salir_temprano'][0]['horas'], 'hora'));
        $this->assertCount(10, $o['salir_temprano']);

        // a las 12:10 ya no se ofrecen las 11:00, 11:30 ni 12:00
        $this->travelTo('2026-12-14 12:10:00');
        $this->entrar('111111');   // la sesión se cerró por inactividad
        $hoy = $this->getJson('/kiosko/api/permisos')->json('opciones.salir_temprano.0.horas');
        $this->assertSame(['14:30', '14:00', '13:30', '13:00', '12:30'], array_column($hoy, 'hora'));
    }

    public function test_lo_pide_lo_aprueba_su_jefe_y_caseta_lo_ve(): void
    {
        $this->entrar('111111');
        $this->postJson('/kiosko/api/permisos', ['tipo' => 'salir_temprano', 'fecha' => '2026-12-14', 'minutos' => 120, 'motivo' => 'Cita médica'])
            ->assertCreated()->assertJson(['folio' => 'PER-00001', 'tipo_nombre' => 'Salir temprano', 'hora' => '13:00', 'estado' => 'con_jefe', 'estado_nombre' => 'Con tu jefe', 'jefe' => 'Jefe Prueba']);
        $this->assertDatabaseHas('bitacora', ['accion' => 'Solicitó permiso por horas']);
        $this->postJson('/kiosko/api/permisos', ['tipo' => 'salir_temprano', 'fecha' => '2026-12-14', 'minutos' => 60, 'motivo' => 'Otro motivo'])
            ->assertStatus(422)->assertJsonPath('message', 'Ya pediste salir temprano ese día (folio PER-00001).');
        $this->getJson('/kiosko/api/permisos')->assertJsonPath('opciones.salir_temprano.0.ocupado', 'PER-00001')->assertJsonPath('permisos.0.folio', 'PER-00001');
        // llegar tarde el mismo día sí se puede pedir aparte; lo que no está en la lista, no
        $this->postJson('/kiosko/api/permisos', ['tipo' => 'llegar_tarde', 'fecha' => '2026-12-16', 'minutos' => 60, 'motivo' => 'Cita médica'])->assertStatus(422)->assertJsonPath('message', 'Ese día ya no se puede elegir. Elige otro.');
        $this->postJson('/kiosko/api/permisos', ['tipo' => 'llegar_tarde', 'fecha' => '2026-12-15', 'minutos' => 45, 'motivo' => 'Cita médica'])->assertStatus(422)->assertJsonPath('message', 'Esa hora ya pasó o no se puede elegir. Elige otra.');
        $this->postJson('/kiosko/api/permisos', ['tipo' => 'llegar_tarde', 'fecha' => '2026-12-15', 'minutos' => 60, 'motivo' => 'Porque sí'])->assertStatus(422)->assertJsonValidationErrors(['motivo' => 'Elige el motivo.']);

        // caseta no lo ve mientras no esté aprobado
        $this->entrar('555555');
        $this->getJson('/kiosko/api/caseta')->assertJsonPath('permisos', []);

        // otro jefe no puede; el suyo sí
        $this->entrar('444444');
        $this->postJson('/kiosko/api/equipo/permisos/1/autorizar')->assertForbidden();
        $this->entrar('333333');
        $this->getJson('/kiosko/api/yo')->assertJsonPath('por_autorizar', 1);
        $this->getJson('/kiosko/api/equipo/permisos')->assertOk()->assertJsonCount(1, 'pendientes')
            ->assertJsonPath('pendientes.0.nombre', 'Empleado Prueba')->assertJsonPath('pendientes.0.hora', '13:00')->assertJsonPath('pendientes.0.motivo', 'Cita médica');
        $this->postJson('/kiosko/api/equipo/permisos/1/autorizar')->assertOk();
        $this->postJson('/kiosko/api/equipo/permisos/1/autorizar')->assertStatus(409);
        $this->getJson('/kiosko/api/equipo/permisos')->assertJsonCount(0, 'pendientes')->assertJsonPath('resueltas.0.estado_jefe', 'Aprobaste');
        $this->assertDatabaseHas('bitacora', ['accion' => 'Aprobó permiso por horas como jefe directo']);

        // caseta: sale hoy a las 13:00, aprobado por Jefe Prueba
        $this->entrar('555555');
        $this->getJson('/kiosko/api/caseta')->assertJsonCount(1, 'permisos')
            ->assertJsonPath('permisos.0.hora', '13:00')->assertJsonPath('permisos.0.tipo', 'salir_temprano')
            ->assertJsonPath('permisos.0.jefe', 'Jefe Prueba')->assertJsonPath('permisos.0.empleado.numero', '111111');
        // mañana ya no es de hoy
        $this->travelTo('2026-12-15 08:00:00');
        $this->entrar('555555');
        $this->getJson('/kiosko/api/caseta')->assertJsonPath('permisos', []);

        $this->entrar('111111');
        $this->getJson('/kiosko/api/permisos')->assertJsonPath('permisos.0.estado_nombre', 'Aprobado');
    }

    public function test_rechazo_con_motivo_y_sin_jefe_no_se_puede(): void
    {
        $this->entrar('222222');
        $this->postJson('/kiosko/api/permisos', ['tipo' => 'llegar_tarde', 'fecha' => '2026-12-15', 'minutos' => 60, 'motivo' => 'Trámite personal'])->assertCreated()->assertJsonPath('hora', '7:00');

        $this->entrar('444444');
        $this->postJson('/kiosko/api/equipo/permisos/1/rechazar')->assertStatus(422)->assertJsonValidationErrors(['motivo' => 'Elige el motivo del rechazo.']);
        $this->postJson('/kiosko/api/equipo/permisos/1/rechazar', ['motivo' => 'No hay quién te cubra'])->assertOk();
        $this->assertDatabaseHas('bitacora', ['accion' => 'Rechazó permiso por horas como jefe directo']);

        // ve el motivo y puede pedir otro para ese día
        $this->entrar('222222');
        $this->getJson('/kiosko/api/permisos')->assertJsonPath('permisos.0.estado_nombre', 'No aprobado')->assertJsonPath('permisos.0.jefe_motivo', 'No hay quién te cubra')
            ->assertJsonPath('opciones.llegar_tarde.0.ocupado', null);
        $this->postJson('/kiosko/api/permisos', ['tipo' => 'llegar_tarde', 'fecha' => '2026-12-15', 'minutos' => 30, 'motivo' => 'Trámite personal'])->assertCreated();

        // 333333 no tiene jefe en la plantilla: lo pide en RH
        $this->entrar('333333');
        $this->postJson('/kiosko/api/permisos', ['tipo' => 'salir_temprano', 'fecha' => '2026-12-14', 'minutos' => 60, 'motivo' => 'Cita médica'])
            ->assertStatus(422)->assertJsonPath('message', 'No encontramos a tu jefe en la plantilla. Pide este permiso en RH.');
        $this->getJson('/kiosko/api/permisos')->assertJsonPath('jefe', null);
    }

    public function test_caseta_ve_hoy_los_de_la_madrugada_de_tercer_turno(): void
    {
        Empleado::where('numero_nomina', '222222')->update(['turno' => '3er turno']);   // 24:00 a 6:00
        $this->entrar('222222');
        $o = $this->getJson('/kiosko/api/permisos')->json('opciones.llegar_tarde.0');
        $this->assertSame('2026-12-14', $o['fecha']);   // hoy todavía no entra
        $this->assertSame('0:30', $o['horas'][0]['hora']);
        $this->postJson('/kiosko/api/permisos', ['tipo' => 'llegar_tarde', 'fecha' => '2026-12-14', 'minutos' => 30, 'motivo' => 'Asunto familiar'])->assertCreated();
        $this->entrar('444444');
        $this->postJson('/kiosko/api/equipo/permisos/1/autorizar')->assertOk();

        $this->entrar('555555');
        $this->getJson('/kiosko/api/caseta')->assertJsonCount(1, 'permisos')->assertJsonPath('permisos.0.momento', '2026-12-15 00:30');
    }

    public function test_turnos_de_noche_cruzan_la_medianoche(): void
    {
        $lunes = CarbonImmutable::parse('2026-12-14');
        $hora = fn (string $turno, string $tipo, int $min) => PermisosHoras::momento(PermisosHoras::horario($turno), $tipo, $lunes, $min)?->format('Y-m-d H:i');
        $this->assertSame('2026-12-15 00:30', $hora('3', 'llegar_tarde', 30));     // 24:00 a 6:00
        $this->assertSame('2026-12-15 05:00', $hora('3', 'salir_temprano', 60));
        $this->assertSame('2026-12-15 05:00', $hora('4', 'salir_temprano', 60));   // 18:00 a 6:00
        $this->assertSame('2026-12-14 19:00', $hora('4', 'llegar_tarde', 60));
        $this->assertSame('2026-12-14 23:30', $hora('2', 'salir_temprano', 30));   // 15:30 a 24:00
        $this->assertNull(PermisosHoras::horario('turno raro'));
        $this->assertNull($hora('turno raro', 'llegar_tarde', 30));
    }

    public function test_pide_sesion(): void
    {
        $this->getJson('/kiosko/api/permisos')->assertStatus(401);
        $this->postJson('/kiosko/api/permisos', [])->assertStatus(401);
    }
}
