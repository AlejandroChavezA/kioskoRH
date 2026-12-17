<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\SolicitudVacaciones;
use App\Models\User;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_recorrido_completo_el_jefe_directo_la_aprueba_y_rh_la_ve_en_su_reporte(): void
    {
        $this->entrar('111111');
        $this->getJson('/kiosko/api/vacaciones')->assertOk()->assertJson(['jefe' => 'Jefe Prueba', 'calendario' => ['primer_dia' => '2026-12-03']]);
        $s = $this->pedir('2026-12-07', '2026-12-12')->assertCreated()
            ->assertJson(['dias' => 5, 'tipo' => 'vacaciones', 'estado' => 'con_jefe', 'estado_nombre' => 'Con tu jefe', 'jefe' => 'Jefe Prueba'])->json();
        $id = SolicitudVacaciones::where('folio', $s['folio'])->value('id');
        $this->assertSame('2026-12-14', SolicitudVacaciones::find($id)->regreso->format('Y-m-d')); // 1er turno: lunes a viernes; el 12 es sábado y el 13 domingo

        // RH no la aprueba: la aprueba el jefe directo
        $this->actingAs($this->rh())->postJson("/admin/api/vacaciones/{$id}/aprobar")->assertStatus(409);

        // un salary sin gente a cargo no ve solicitudes de equipo
        $this->entrar('222222');
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertForbidden();

        // el gerente tiene gente a cargo, pero no es el jefe directo de este operador
        $this->entrar('444444');
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertOk()->assertJsonCount(0, 'pendientes');
        $this->postJson("/kiosko/api/equipo/vacaciones/{$id}/autorizar")->assertForbidden();

        // su coordinador sí la ve y la aprueba: con eso queda aprobada (después de publicado el saldo)
        $this->travel(1)->hours();
        $this->entrar('333333');
        $this->getJson('/kiosko/api/yo')->assertJson(['por_autorizar' => 1]);
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertOk()
            ->assertJsonPath('pendientes.0.nombre', 'Empleado Prueba')->assertJsonPath('pendientes.0.dias', 5)->assertJsonPath('pendientes.0.tipo', 'vacaciones');
        $this->postJson("/kiosko/api/equipo/vacaciones/{$id}/autorizar")->assertOk()->assertJson(['estado' => 'aprobada']);
        $this->postJson("/kiosko/api/equipo/vacaciones/{$id}/autorizar")->assertStatus(409);
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertJsonCount(0, 'pendientes')->assertJsonPath('resueltas.0.estado_nombre', 'Aprobaste');

        // RH la ve en su reporte, ya aprobada, y no tiene nada que hacer
        $this->actingAs($this->rh())->getJson('/admin/api/vacaciones')->assertOk()
            ->assertJsonPath('solicitudes.0.estado', 'aprobada')->assertJsonPath('solicitudes.0.jefe', 'Jefe Prueba')->assertJsonPath('solicitudes.0.tipo', 'vacaciones');
        $this->postJson("/admin/api/vacaciones/{$id}/aprobar")->assertStatus(409);

        // al empleado le descuentan los 5 días de su saldo (9,5 en el seeder)
        $this->entrar('111111');
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('solicitudes.0.estado_nombre', 'Aprobada')
            ->assertJsonPath('solicitudes.0.jefe', 'Jefe Prueba')->assertJsonPath('solicitudes.0.enviada', '2026-12-02')
            ->assertJsonPath('solicitudes.0.jefe_resuelto', '2026-12-02')->assertJsonPath('solicitudes.0.rh_resuelto', null)
            ->assertJsonPath('saldo.disponibles', 4.5);
    }

    public function test_sin_dias_suficientes_puede_pedir_permiso_sin_goce_de_sueldo(): void
    {
        // 222222 tiene 0,5 días en el seeder
        $this->entrar('222222');
        $this->pedir('2026-12-14', '2026-12-15')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'sin goce'));

        $s = $this->postJson('/kiosko/api/vacaciones', ['inicio' => '2026-12-14', 'fin' => '2026-12-15', 'nss' => $this->nss, 'sin_goce' => true])
            ->assertCreated()->assertJson(['tipo' => 'sin_goce', 'tipo_nombre' => 'Permiso sin goce de sueldo', 'dias' => 2, 'dias_vacaciones' => 0, 'dias_sin_goce' => 2,
                'vacaciones_hasta' => null, 'sin_goce_desde' => '2026-12-14', 'estado' => 'con_jefe', 'jefe' => 'Jefe Prueba Dos'])->json();
        // no usa días de vacaciones
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('saldo.disponibles', 0.5)->assertJsonPath('solicitudes.0.tipo', 'sin_goce');

        // si sí le alcanzan, no se acepta como permiso sin goce
        $this->entrar('111111');
        $this->postJson('/kiosko/api/vacaciones', ['inicio' => '2026-12-14', 'fin' => '2026-12-15', 'nss' => $this->nss, 'sin_goce' => true])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Te alcanzan'));
        $this->postJson('/kiosko/api/vacaciones', ['inicio' => '2026-12-14', 'fin' => '2026-12-15', 'nss' => $this->nss, 'sin_goce' => 'quizá'])->assertStatus(422);

        // el jefe lo aprueba igual que unas vacaciones; RH lo ve como permiso sin goce
        $id = SolicitudVacaciones::where('folio', $s['folio'])->value('id');
        $this->entrar('444444');
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertJsonPath('pendientes.0.tipo', 'sin_goce');
        $this->postJson("/kiosko/api/equipo/vacaciones/{$id}/autorizar")->assertOk()->assertJson(['estado' => 'aprobada']);
        $this->actingAs($this->rh())->getJson('/admin/api/vacaciones')->assertJsonPath('solicitudes.0.tipo', 'sin_goce')->assertJsonPath('solicitudes.0.estado', 'aprobada');

        $this->entrar('222222');
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('saldo.disponibles', 0.5);
    }

    public function test_si_no_alcanzan_se_usan_sus_dias_y_el_resto_va_sin_goce(): void
    {
        // 111111 tiene 9,5: pide 10 días hábiles (7 al 18 de diciembre) → 9 de vacaciones y 1 sin goce; el medio día se queda
        $this->entrar('111111');
        $this->pedir('2026-12-07', '2026-12-18')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'sin goce'));
        $this->postJson('/kiosko/api/vacaciones', ['inicio' => '2026-12-07', 'fin' => '2026-12-18', 'nss' => $this->nss, 'sin_goce' => true])
            ->assertCreated()->assertJson(['tipo' => 'mixta', 'dias' => 10, 'dias_vacaciones' => 9, 'dias_sin_goce' => 1,
                'vacaciones_hasta' => '2026-12-17', 'sin_goce_desde' => '2026-12-18', 'regreso' => '2026-12-21']);
        // solo los 9 de vacaciones salen del saldo
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('saldo.en_proceso', 9)->assertJsonPath('saldo.disponibles', 0.5);

        $this->travel(1)->hours();
        $this->entrar('333333');
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertJsonPath('pendientes.0.tipo', 'mixta')->assertJsonPath('pendientes.0.dias_sin_goce', 1);
        $this->postJson('/kiosko/api/equipo/vacaciones/'.SolicitudVacaciones::value('id').'/autorizar')->assertOk();
        $this->actingAs($this->rh())->getJson('/admin/api/vacaciones')->assertJsonPath('solicitudes.0.dias_vacaciones', 9)->assertJsonPath('solicitudes.0.sin_goce_desde', '2026-12-18');

        $this->entrar('111111');
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('saldo.aprobadas_sin_reflejar', 9)->assertJsonPath('saldo.disponibles', 0.5);
    }

    public function test_se_toca_cada_dia_y_pueden_ser_sueltos(): void
    {
        $this->entrar('111111');
        $dias = fn (array $fechas, array $extra = []) => $this->postJson('/kiosko/api/vacaciones', ['fechas' => $fechas, 'nss' => $this->nss] + $extra);

        // lunes 7, jueves 10 y lunes 14: 3 días que no van seguidos; llegan en cualquier orden
        $dias(['2026-12-14', '2026-12-07', '2026-12-10'])->assertCreated()
            ->assertJson(['dias' => 3, 'inicio' => '2026-12-07', 'fin' => '2026-12-14', 'regreso' => '2026-12-15', 'seguidos' => false,
                'fechas' => ['2026-12-07', '2026-12-10', '2026-12-14']]);
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('saldo.en_proceso', 3);

        // el martes 8 queda libre aunque esté entre esos días; el jueves 10 ya está pedido
        $dias(['2026-12-08'])->assertCreated()->assertJson(['seguidos' => true]);
        $dias(['2026-12-10', '2026-12-11'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Ya tienes una solicitud'));

        // solo días que trabaja: ni descanso, ni festivo, ni bloqueado; y sin repetir
        $dias(['2026-12-12'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'día de descanso o festivo'));
        $dias(['2026-12-25'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'día de descanso o festivo'));
        $dias(['2026-12-28'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'inventario'));
        $dias(['2026-12-16', '2026-12-16'])->assertStatus(422);
        $dias([])->assertStatus(422);
        $dias(['2026-12-01'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'ya no se pueden solicitar'));

        // su jefe ve los días exactos
        $this->entrar('333333');
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertJsonPath('pendientes.0.fechas', ['2026-12-07', '2026-12-10', '2026-12-14']);
        // y RH también
        $this->actingAs($this->rh())->getJson('/admin/api/vacaciones')->assertJsonPath('solicitudes.1.fechas', ['2026-12-07', '2026-12-10', '2026-12-14']);
    }

    public function test_se_puede_regresar_a_elegir_por_periodo(): void
    {
        // interruptor por si el cliente prefiere como antes (KIOSKO_VAC_SELECCION=periodo); por omisión, día por día
        $this->entrar('111111');
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('calendario.seleccion', 'dias');
        config(['kiosko.vacaciones.seleccion' => 'periodo']);
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('calendario.seleccion', 'periodo');
        // el servidor acepta las dos formas, sin importar el modo
        $this->pedir('2026-12-07', '2026-12-09')->assertCreated()->assertJson(['dias' => 3, 'seguidos' => true, 'fechas' => ['2026-12-07', '2026-12-08', '2026-12-09']]);
    }

    public function test_dias_sueltos_que_no_alcanzan_usan_primero_sus_vacaciones(): void
    {
        // 333333 tiene 5,5: 7 días sueltos → los 5 primeros de vacaciones y los 2 últimos sin goce
        $this->entrar('333333');
        $fechas = ['2026-12-07', '2026-12-09', '2026-12-11', '2026-12-14', '2026-12-16', '2026-12-18', '2026-12-22'];
        $this->postJson('/kiosko/api/vacaciones', ['fechas' => $fechas, 'nss' => $this->nss, 'sin_goce' => true])->assertCreated()
            ->assertJson(['tipo' => 'mixta', 'dias' => 7, 'dias_vacaciones' => 5, 'dias_sin_goce' => 2, 'seguidos' => false,
                'vacaciones_hasta' => '2026-12-16', 'sin_goce_desde' => '2026-12-18', 'regreso' => '2026-12-23']);
    }

    public function test_el_empleado_cancela_mientras_no_este_aprobada(): void
    {
        $this->entrar('111111');
        $id = $this->pedir('2026-12-07', '2026-12-08')->assertCreated()->json('id');
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('saldo.disponibles', 7.5);

        // nadie más puede cancelarla
        $this->entrar('222222');
        $this->postJson("/kiosko/api/vacaciones/{$id}/cancelar")->assertForbidden();

        $this->entrar('111111');
        $this->postJson("/kiosko/api/vacaciones/{$id}/cancelar")->assertOk()->assertJson(['estado' => 'cancelada']);
        $this->postJson("/kiosko/api/vacaciones/{$id}/cancelar")->assertStatus(409);
        // los días regresan, las fechas quedan libres y el jefe ya no la ve
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('saldo.disponibles', 9.5)->assertJsonPath('solicitudes.0.estado_nombre', 'Cancelada');
        $this->entrar('333333');
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertJsonCount(0, 'pendientes');
        $this->postJson("/kiosko/api/equipo/vacaciones/{$id}/autorizar")->assertStatus(409);

        // ya aprobada, no se cancela desde el kiosco
        $this->entrar('111111');
        $otra = $this->pedir('2026-12-07', '2026-12-08')->assertCreated()->json('id');
        $this->entrar('333333');
        $this->postJson("/kiosko/api/equipo/vacaciones/{$otra}/autorizar")->assertOk();
        $this->entrar('111111');
        $this->postJson("/kiosko/api/vacaciones/{$otra}/cancelar")->assertStatus(409)->assertJsonPath('message', fn ($m) => str_contains($m, 'supervisor o con RH'));
    }

    public function test_permiso_sin_goce_aunque_tenga_vacaciones(): void
    {
        // 111111 tiene 9,5 días: elige permiso sin goce para no gastarlos
        $this->entrar('111111');
        $this->postJson('/kiosko/api/vacaciones', ['fechas' => ['2026-12-14', '2026-12-16'], 'nss' => $this->nss, 'tipo' => 'sin_goce'])
            ->assertCreated()->assertJson(['tipo' => 'sin_goce', 'tipo_nombre' => 'Permiso sin goce de sueldo', 'dias' => 2, 'dias_vacaciones' => 0, 'dias_sin_goce' => 2,
                'vacaciones_hasta' => null, 'sin_goce_desde' => '2026-12-14', 'estado' => 'con_jefe', 'jefe' => 'Jefe Prueba']);
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('saldo.disponibles', 9.5)->assertJsonPath('saldo.en_proceso', 0);
        $this->assertDatabaseHas('bitacora', ['accion' => 'Solicitó permiso sin goce de sueldo']);

        // más días de los que tiene de vacaciones también: todos sin goce, sin mezclar
        $this->postJson('/kiosko/api/vacaciones', ['inicio' => '2026-12-31', 'fin' => '2027-01-15', 'nss' => $this->nss, 'tipo' => 'sin_goce'])
            ->assertCreated()->assertJson(['tipo' => 'sin_goce', 'dias_vacaciones' => 0]);
        // y se cruza con sus días pedidos igual que unas vacaciones
        $this->postJson('/kiosko/api/vacaciones', ['fechas' => ['2026-12-16'], 'nss' => $this->nss, 'tipo' => 'sin_goce'])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Ya tienes una solicitud'));
        $this->postJson('/kiosko/api/vacaciones', ['fechas' => ['2026-12-17'], 'nss' => $this->nss, 'tipo' => 'otro'])->assertStatus(422);

        // sin saldo cargado también se puede
        DB::table('saldos_vacaciones')->delete();
        $this->postJson('/kiosko/api/vacaciones', ['fechas' => ['2026-12-17'], 'nss' => $this->nss, 'tipo' => 'sin_goce'])->assertCreated()->assertJson(['tipo' => 'sin_goce']);
    }

    public function test_sin_saldo_cargado_no_hay_permiso_sin_goce(): void
    {
        DB::table('saldos_vacaciones')->delete();
        $this->entrar('222222');
        $this->postJson('/kiosko/api/vacaciones', ['inicio' => '2026-12-14', 'fin' => '2026-12-15', 'nss' => $this->nss, 'sin_goce' => true])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'saldo no está disponible'));
        $this->pedir('2026-12-14', '2026-12-15')->assertCreated()->assertJson(['tipo' => 'vacaciones']);
    }

    public function test_el_jefe_rechaza_con_motivo_y_ya_no_llega_a_rh(): void
    {
        $this->entrar('111111');
        $this->pedir('2026-12-14', '2026-12-15')->assertCreated();
        $id = SolicitudVacaciones::value('id');

        $this->entrar('333333');
        $this->postJson("/kiosko/api/equipo/vacaciones/{$id}/rechazar")->assertStatus(422);
        $this->postJson("/kiosko/api/equipo/vacaciones/{$id}/rechazar", ['motivo' => 'Cierre de mes'])->assertOk();

        $this->entrar('111111');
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

    public function test_dias_sueltos_respetan_el_turno_de_fin_de_semana(): void
    {
        $dias = fn (array $fechas) => $this->postJson('/kiosko/api/vacaciones', ['fechas' => $fechas, 'nss' => $this->nss]);

        // 4to turno (viernes, sábado y domingo): el lunes descansa; viernes 11, sábado 12 y domingo 13 van seguidos
        Empleado::where('numero_nomina', '111111')->update(['turno' => '4to turno']);
        $this->entrar('111111');
        $dias(['2026-12-07'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'descanso'));
        $dias(['2026-12-11', '2026-12-12', '2026-12-13'])->assertCreated()
            ->assertJson(['dias' => 3, 'seguidos' => true, 'regreso' => '2026-12-18']);

        // 5to turno (viernes a lunes): domingo 13 y lunes 14 van seguidos; viernes 18 y lunes 21 no (se salta sábado y domingo)
        Empleado::where('numero_nomina', '222222')->update(['turno' => '5to turno']);
        $this->entrar('222222');
        $dias(['2026-12-15'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'descanso'));
        $this->postJson('/kiosko/api/vacaciones', ['fechas' => ['2026-12-13', '2026-12-14'], 'nss' => $this->nss, 'sin_goce' => true])
            ->assertCreated()->assertJson(['dias' => 2, 'seguidos' => true, 'regreso' => '2026-12-18']);
        $this->postJson('/kiosko/api/vacaciones', ['fechas' => ['2026-12-18', '2026-12-21'], 'nss' => $this->nss, 'sin_goce' => true])
            ->assertCreated()->assertJson(['dias' => 2, 'seguidos' => false]);

        // su jefe ve si van seguidos según el turno de cada quien, no el suyo
        $this->entrar('444444');
        $this->getJson('/kiosko/api/equipo/vacaciones')->assertJsonPath('pendientes.0.seguidos', true)->assertJsonPath('pendientes.1.seguidos', false);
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
