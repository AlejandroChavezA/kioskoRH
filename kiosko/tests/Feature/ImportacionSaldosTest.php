<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Importacion;
use App\Models\SolicitudVacaciones;
use App\Models\User;
use App\Services\Importacion\ImportadorPlantilla;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * Archivo de saldos de vacaciones. Usa los usuarios de prueba (planta PRUEBA): 111111, 222222, 333333, 444444.
 */
class ImportacionSaldosTest extends TestCase
{
    use RefreshDatabase;

    // Encabezados en el orden en que llega el Excel del cliente
    private const ENCABEZADO = 'Planta,Número,Nombre,Ingreso,Puesto,Categoria,Turno,Tabla Prestaciones,Nombre Supervisor,Numero Departamento,Nombre Departamento,Saldo Total sumando Proporcion';

    private const NOMBRES = ['111111' => 'Empleado Prueba', '222222' => 'Empleado Prueba Dos', '333333' => 'Jefe Prueba', '444444' => 'Jefe Prueba Dos'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-02 10:00:00'); // miércoles
        $this->seed(UsuarioPruebaSeeder::class);
        // el seeder les pone saldo a los de prueba; aquí cada prueba parte sin saldos cargados
        DB::table('saldos_vacaciones')->delete();
        // estos archivos traen a los cuatro primeros; el de caseta (555555) no, y contaría como faltante
        $caseta = Empleado::where('planta', 'PRUEBA')->where('numero_nomina', '555555')->value('id');
        DB::table('personal_caseta')->where('empleado_id', $caseta)->delete();
        DB::table('accesos_kiosco')->where('empleado_id', $caseta)->delete();
        Empleado::whereKey($caseta)->delete();
    }

    /** @param array<string, string> $saldos número => saldo */
    private function contenido(array $saldos): string
    {
        $filas = [self::ENCABEZADO];
        foreach ($saldos as $num => $saldo) {
            $nombre = self::NOMBRES[$num] ?? 'Alguien Más';
            $filas[] = "PRUEBA,{$num},{$nombre},01/01/2020,Operador,Sindicalizado,1er turno,Sindicalizado LFT,Jefe Prueba,100,Pruebas,\"{$saldo}\"";
        }

        return implode("\n", $filas)."\n";
    }

    private function subir(string $contenido): TestResponse
    {
        $archivo = UploadedFile::fake()->createWithContent('saldos.csv', $contenido);

        return $this->actingAs($this->rh(), 'web')
            ->post('/admin/api/importaciones', ['archivo' => $archivo], ['Accept' => 'application/json']);
    }

    private function publicar(array $saldos): Importacion
    {
        $id = $this->subir($this->contenido($saldos))->assertCreated()->json('id');
        $this->actingAs($this->rh(), 'web')->postJson("/admin/api/importaciones/{$id}/publicar")->assertOk();

        return Importacion::find($id);
    }

    private function rh(): User
    {
        return User::firstOrCreate(['usuario' => 'rh.saldos'], ['name' => 'RH', 'password' => 'secreto123', 'rol' => 'admin_rh', 'secciones' => ['integraciones', 'vacaciones']]);
    }

    private function entrar(string $numero): void
    {
        $this->postJson('/kiosko/api/salir');
        $this->postJson('/kiosko/api/entrar', ['numero' => $numero, 'nss' => str_repeat($numero[0], 11)])->assertOk();
    }

    public function test_se_reconoce_solo_se_revisa_y_se_publica(): void
    {
        $r = $this->subir($this->contenido(['111111' => '12.5', '222222' => '7,25', '333333' => '0', '444444' => '20']))
            ->assertCreated()
            ->assertJson(['tipo' => 'saldos_vacaciones', 'estado' => 'revisada', 'total' => 4, 'nuevos' => 4, 'faltantes' => 0, 'errores' => []]);
        $this->assertSame(0, DB::table('saldos_vacaciones')->count()); // revisar no publica
        $this->assertSame('12,5', $r->json('vista_previa.nuevos.0.saldo'));

        $this->actingAs($this->rh(), 'web')->postJson('/admin/api/importaciones/'.$r->json('id').'/publicar')->assertOk()->assertJson(['estado' => 'publicada']);
        $this->assertSame(4, DB::table('saldos_vacaciones')->count());
        $this->assertEquals(7.25, DB::table('saldos_vacaciones')->where('numero_nomina', '222222')->value('saldo'));
        $this->assertSame('Pruebas', DB::table('saldos_vacaciones')->where('numero_nomina', '111111')->value('nombre_departamento'));

        // los datos del empleado no los toca: solo cambian con la plantilla
        $this->assertSame('Operador de producción', Empleado::where('numero_nomina', '111111')->value('puesto'));

        $this->entrar('111111');
        $this->getJson('/kiosko/api/vacaciones')->assertOk()
            ->assertJson(['saldo' => ['nomina' => 12.5, 'al' => '2026-12-02', 'en_proceso' => 0, 'disponibles' => 12.5]]);
    }

    public function test_el_saldo_descuenta_lo_que_esta_en_proceso_y_no_deja_pedir_de_mas(): void
    {
        $this->publicar(['111111' => '5', '222222' => '10', '333333' => '10', '444444' => '10']);
        $this->entrar('111111');

        $this->postJson('/kiosko/api/vacaciones', ['inicio' => '2026-12-07', 'fin' => '2026-12-09', 'nss' => '11111111111'])->assertCreated(); // 3 días
        $this->getJson('/kiosko/api/vacaciones')->assertJson(['saldo' => ['nomina' => 5, 'en_proceso' => 3, 'disponibles' => 2]]);

        $this->postJson('/kiosko/api/vacaciones', ['inicio' => '2026-12-14', 'fin' => '2026-12-16', 'nss' => '11111111111'])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'tienes 2 disponibles'));
        $this->assertSame(1, SolicitudVacaciones::count());
    }

    public function test_aprobadas_despues_de_publicar_se_descuentan_y_las_anteriores_no(): void
    {
        $e = Empleado::where('numero_nomina', '111111')->first();
        $base = ['empleado_id' => $e->id, 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-11-03', 'dias' => 2, 'estado' => SolicitudVacaciones::APROBADA];
        SolicitudVacaciones::forceCreate($base + ['rh_resuelto_en' => now()->subDays(3)]); // nómina ya la descontó

        $this->publicar(['111111' => '10', '222222' => '10', '333333' => '10', '444444' => '10']);
        $this->travel(1)->days();
        SolicitudVacaciones::forceCreate(['fecha_inicio' => '2026-12-21', 'fecha_fin' => '2026-12-22', 'rh_resuelto_en' => now()] + $base);

        $this->entrar('111111');
        $this->getJson('/kiosko/api/vacaciones')->assertJson(['saldo' => ['nomina' => 10, 'aprobadas_sin_reflejar' => 2, 'disponibles' => 8]]);
    }

    public function test_sin_saldo_cargado_no_se_bloquea_la_solicitud(): void
    {
        $this->entrar('111111');
        $this->getJson('/kiosko/api/vacaciones')->assertOk()->assertJson(['saldo' => null]);
        $this->postJson('/kiosko/api/vacaciones', ['inicio' => '2026-12-07', 'fin' => '2026-12-12', 'nss' => '11111111111'])->assertCreated();
    }

    public function test_cada_carga_reemplaza_la_foto_y_pide_confirmar_si_faltan_muchos(): void
    {
        $this->publicar(['111111' => '10', '222222' => '10', '333333' => '10', '444444' => '10']);

        // 222222 ya no viene: 1 de 4 (25 %) supera el umbral
        $id = $this->subir($this->contenido(['111111' => '9', '333333' => '10', '444444' => '10']))
            ->assertCreated()->assertJson(['cambios' => 1, 'sin_cambios' => 2, 'faltantes' => 1, 'requiere_confirmacion' => true])
            ->assertJsonPath('vista_previa.cambios.0', ['numero' => '111111', 'nombre' => 'Empleado Prueba', 'antes' => '10', 'despues' => '9'])
            ->assertJsonPath('vista_previa.faltantes.0.numero', '222222')
            ->json('id');

        $this->actingAs($this->rh(), 'web')->postJson("/admin/api/importaciones/{$id}/publicar")->assertStatus(422);
        $this->assertSame(4, DB::table('saldos_vacaciones')->count());

        $this->actingAs($this->rh(), 'web')->postJson("/admin/api/importaciones/{$id}/publicar", ['confirmar' => true])->assertOk();
        $this->assertSame(3, DB::table('saldos_vacaciones')->count());

        // sin saldo, el kiosco no muestra uno viejo
        $this->entrar('222222');
        $this->getJson('/kiosko/api/vacaciones')->assertJson(['saldo' => null]);
    }

    public function test_errores_no_publican_nada(): void
    {
        $r = $this->subir($this->contenido(['111111' => 'diez', '222222' => '5', '333333' => '5']).self::ENCABEZADO."\n")
            ->assertCreated()->assertJson(['estado' => 'con_errores']);
        $this->assertTrue(collect($r->json('errores'))->contains(fn ($e) => str_contains($e, 'saldo no válido "diez"')));

        $repetido = $this->contenido(['111111' => '5', '222222' => '5'])."PRUEBA,111111,Empleado Prueba,,,,,,,,,3\n";
        $r = $this->subir($repetido)->assertJson(['estado' => 'con_errores']);
        $this->assertTrue(collect($r->json('errores'))->contains(fn ($e) => str_contains($e, 'repetido')));

        $this->assertSame(0, DB::table('saldos_vacaciones')->count());
        $this->assertSame(0, DB::table('saldos_vacaciones_staging')->count());
    }

    public function test_avisa_numeros_fuera_de_la_plantilla_y_nombres_distintos(): void
    {
        $contenido = $this->contenido(['111111' => '5', '222222' => '5', '333333' => '5', '444444' => '5', '999999' => '3']);
        $contenido = str_replace('PRUEBA,222222,Empleado Prueba Dos', 'PRUEBA,222222,Otra Persona', $contenido);

        $r = $this->subir($contenido)->assertCreated()->assertJson(['estado' => 'revisada', 'nuevos' => 5]);
        $avisos = implode(' | ', $r->json('avisos'));
        $this->assertStringContainsString('1 número no está en la plantilla (999999)', $avisos);
        $this->assertStringContainsString('nombre distinto al de la plantilla (222222)', $avisos);

        // el saldo del que no está en la plantilla se guarda y aparece cuando llegue
        $this->actingAs($this->rh(), 'web')->postJson('/admin/api/importaciones/'.$r->json('id').'/publicar')->assertOk();
        $this->assertSame(5, DB::table('saldos_vacaciones')->count());
    }

    public function test_un_archivo_de_saldos_nunca_se_publica_como_plantilla(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'saldos').'.csv';
        file_put_contents($ruta, $this->contenido(['111111' => '5']));
        $imp = app(ImportadorPlantilla::class)->cargar($ruta);
        unlink($ruta);

        $this->assertSame(Importacion::CON_ERRORES, $imp->estado);
        $this->assertStringContainsString('saldos de vacaciones', $imp->errores[0]);
        $this->assertSame('11111111111', Empleado::where('numero_nomina', '111111')->value('nss'));
    }

    public function test_el_comando_tambien_reconoce_el_archivo(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'saldos').'.csv';
        file_put_contents($ruta, $this->contenido(['111111' => '5', '222222' => '5', '333333' => '5', '444444' => '5']));

        $this->artisan('plantilla:importar', ['archivo' => $ruta, '--publicar' => true])
            ->expectsOutputToContain('Saldos de vacaciones')
            ->assertSuccessful();
        unlink($ruta);
        $this->assertSame(4, DB::table('saldos_vacaciones')->count());
    }

    /** Formato real del cliente: fecha "10-mar-10" y saldo con coma decimal "62,63" */
    public function test_saldo_con_coma_decimal_en_xlsx_y_csv(): void
    {
        $encabezado = explode(',', self::ENCABEZADO);
        $fila = fn (string $num, $saldo) => ['PRUEBA', $num, self::NOMBRES[$num], '10-mar-10', 'Operador', 'Sindicalizado', '1er turno', 'Sindicalizado LFT', 'Jefe Prueba', '100', 'Pruebas', $saldo];

        // xlsx: el saldo como texto "62,63" y como número de Excel
        $ruta = tempnam(sys_get_temp_dir(), 'saldos').'.xlsx';
        $w = new Writer;
        $w->openToFile($ruta);
        $w->addRow(Row::fromValues($encabezado));
        $w->addRow(Row::fromValues($fila('111111', '62,63')));
        $w->addRow(Row::fromValues($fila('222222', 62.63)));
        $w->addRow(Row::fromValues($fila('333333', 0.629999999999)));
        $w->addRow(Row::fromValues($fila('444444', '1,5')));
        $w->close();
        $this->artisan('plantilla:importar', ['archivo' => $ruta, '--publicar' => true])->assertSuccessful();
        unlink($ruta);
        $saldos = DB::table('saldos_vacaciones')->pluck('saldo', 'numero_nomina')->map(fn ($s) => (float) $s)->all();
        $this->assertEquals(['111111' => 62.63, '222222' => 62.63, '333333' => 0.63, '444444' => 1.5], $saldos);

        // CSV de Excel en español (punto y coma) y CSV con comas y el saldo entre comillas
        foreach ([';' => '62,63', ',' => '"62,63"'] as $sep => $saldo) {
            $contenido = implode($sep, $encabezado)."\n".implode($sep, array_slice($fila('111111', ''), 0, 11)).$sep.$saldo."\n";
            $r = $this->subir($contenido)->assertCreated()->assertJson(['tipo' => 'saldos_vacaciones', 'estado' => 'revisada']);
            $this->assertSame([], $r->json('errores'));
            $this->actingAs($this->rh(), 'web')->postJson('/admin/api/importaciones/'.$r->json('id').'/descartar')->assertOk();
        }

        $this->entrar('111111');
        $this->getJson('/kiosko/api/vacaciones')->assertJsonPath('saldo.disponibles', 62.63);
    }

    public function test_csv_con_coma_decimal_sin_comillas_se_rechaza_en_lugar_de_recortar_el_saldo(): void
    {
        // "62,63" sin comillas en un CSV separado por comas se parte en "62" y "63"
        $r = $this->subir(self::ENCABEZADO."\nPRUEBA,111111,Empleado Prueba,10-mar-10,Operador,Sindicalizado,1er turno,Sindicalizado LFT,Jefe Prueba,100,Pruebas,62,63\n")
            ->assertCreated()->assertJson(['estado' => 'con_errores']);
        $this->assertStringContainsString('más columnas que el encabezado', $r->json('errores.0'));
        $this->assertSame(0, DB::table('saldos_vacaciones')->count());
    }

    public function test_los_dias_se_muestran_con_coma_como_en_el_recibo(): void
    {
        $id = $this->subir($this->contenido(['111111' => '2,5', '222222' => '62,63', '333333' => '10', '444444' => '10']))->json('id');
        $this->assertSame(['2,5', '62,63', '10', '10'], collect($this->actingAs($this->rh(), 'web')->getJson("/admin/api/importaciones/{$id}")->json('vista_previa.nuevos'))->pluck('saldo')->all());
        $this->actingAs($this->rh(), 'web')->postJson("/admin/api/importaciones/{$id}/publicar")->assertOk();

        $this->entrar('111111');
        $this->postJson('/kiosko/api/vacaciones', ['inicio' => '2026-12-07', 'fin' => '2026-12-09', 'nss' => '11111111111'])
            ->assertStatus(422)->assertJsonPath('message', 'Solicitaste 3 días y tienes 2,5 disponibles. Selecciona menos días o solicita los que faltan sin goce de sueldo.');
    }
}
