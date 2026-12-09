<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\EmpleadoCambio;
use App\Models\Importacion;
use App\Services\Importacion\ImportadorPlantilla;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as EscritorXlsx;
use RuntimeException;
use Tests\TestCase;

class ImportacionPlantillaTest extends TestCase
{
    use RefreshDatabase;

    // Encabezados tal como vienen en el Excel del cliente (con acentos, puntos, "#" y "Teléfono" repetido)
    private const ENCABEZADO = ['Planta', 'NúmeroNom', 'Nombre', 'Ingreso', 'Turno', 'Categoria', 'Puesto',
        'Clave Supervisor', 'Nombre Supervisor', 'Centro de costos', 'Product Line', 'Seccion', 'R.F.C.',
        'Nacimiento', 'Género', 'Teléfono', '# de Seguro Social', 'Calle', 'Número Exterior', 'Teléfono',
        'Colonia', 'C. Postal'];

    private array $archivos = [];

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->archivos, 'file_exists'));
        parent::tearDown();
    }

    private function empleado(string $num, string $nombre, array $extra = []): array
    {
        return array_replace([
            'PLANTA1', $num, $nombre, '15/03/2019', '1er turno', 'Operador', 'Operador de ensamble',
            '9001', 'Laura Méndez', 'CC-410', 'Clusters', 'Ensamble final', 'GALM900101AB1',
            '01/01/1990', 'F', '4421234567', '12345678901', 'Av. Siempre Viva', '742', '4427654321',
            'Centro', '76000',
        ], $extra);
    }

    private function csv(array $filas, array $encabezado = self::ENCABEZADO): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'plantilla').'.csv';
        $this->archivos[] = $ruta;
        $f = fopen($ruta, 'w');
        fputcsv($f, $encabezado, escape: '');
        foreach ($filas as $fila) {
            fputcsv($f, $fila, escape: '');
        }
        fclose($f);

        return $ruta;
    }

    private function importar(string $ruta, bool $publicar = true, bool $confirmar = false): Importacion
    {
        $servicio = app(ImportadorPlantilla::class);
        $imp = $servicio->cargar($ruta);
        if ($publicar && $imp->estado === Importacion::REVISADA) {
            $servicio->publicar($imp, $confirmar);
        }

        return $imp->fresh();
    }

    private function base(): array
    {
        return array_map(fn ($i) => $this->empleado((string) (100 + $i), "Empleado {$i}"), range(1, 30));
    }

    public function test_primera_carga_agrega_a_todos(): void
    {
        $imp = $this->importar($this->csv($this->base()));

        $this->assertSame(Importacion::PUBLICADA, $imp->estado);
        $this->assertSame(30, $imp->nuevos);
        $this->assertSame(30, Empleado::count());

        $e = Empleado::where('numero_nomina', '000101')->first();
        $this->assertSame('2019-03-15', $e->fecha_ingreso->format('Y-m-d'));
        $this->assertSame('GALM900101AB1', $e->rfc);
        $this->assertSame('12345678901', $e->nss);
        $this->assertSame('4427654321', $e->telefono_2);
        $this->assertSame('76000', $e->codigo_postal);
        $this->assertSame('009001', $e->clave_supervisor);
    }

    public function test_avisa_de_turnos_que_no_reconoce_sin_bloquear(): void
    {
        $filas = $this->base();
        $filas[0] = $this->empleado('101', 'Empleado 1', [4 => 'Mixto']);
        $filas[1] = $this->empleado('102', 'Empleado 2', [4 => 'Mixto']);
        $filas[2] = $this->empleado('103', 'Empleado 3', [4 => '']);
        $imp = $this->importar($this->csv($filas));

        $this->assertSame(Importacion::PUBLICADA, $imp->estado);
        $this->assertContains('Aviso: turno no reconocido: "Mixto" (2). En vacaciones se les cuenta de lunes a viernes.', $imp->errores);
        $this->assertContains('Aviso: 1 empleado no trae turno. En vacaciones se les cuenta de lunes a viernes.', $imp->errores);
    }

    public function test_si_todo_esta_igual_no_toca_nada(): void
    {
        $this->importar($this->csv($this->base()));
        $antes = Empleado::orderBy('id')->pluck('updated_at', 'id');

        $this->travel(1)->hours();
        $imp = $this->importar($this->csv($this->base()));

        $this->assertSame([0, 0, 30, 0], [$imp->nuevos, $imp->cambios, $imp->sin_cambios, $imp->faltantes]);
        $this->assertEquals($antes, Empleado::orderBy('id')->pluck('updated_at', 'id'));
        $this->assertSame(0, EmpleadoCambio::count());
    }

    public function test_solo_agrega_lo_nuevo_y_actualiza_solo_lo_que_cambio(): void
    {
        $this->importar($this->csv($this->base()));
        $intacto = Empleado::where('numero_nomina', '000105')->first();

        $filas = $this->base();
        $filas[2] = $this->empleado('103', 'Empleado 3', [6 => 'Líder de línea', 4 => '2do turno']); // cambia puesto y turno
        $filas[] = $this->empleado('500', 'Persona Nueva');                                            // nueva

        $imp = $this->importar($this->csv($filas));

        $this->assertSame([1, 1, 29, 0], [$imp->nuevos, $imp->cambios, $imp->sin_cambios, $imp->faltantes]);
        $this->assertSame(31, Empleado::count());

        $cambiado = Empleado::where('numero_nomina', '000103')->first();
        $this->assertSame('Líder de línea', $cambiado->puesto);
        $this->assertSame('2do turno', $cambiado->turno);

        $historial = EmpleadoCambio::where('empleado_id', $cambiado->id)->orderBy('campo')->get();
        $this->assertSame(['puesto', 'turno'], $historial->pluck('campo')->all());
        $this->assertSame('Operador de ensamble', $historial[0]->valor_anterior);
        $this->assertSame('Líder de línea', $historial[0]->valor_nuevo);

        $this->assertEquals($intacto->updated_at, $intacto->fresh()->updated_at);
    }

    public function test_los_que_no_vienen_se_marcan_pero_no_se_borran(): void
    {
        $this->importar($this->csv($this->base()));

        $filas = $this->base();
        unset($filas[0]); // falta el 101 (1 de 30 = 3.3%, bajo el umbral)
        $imp = $this->importar($this->csv(array_values($filas)));

        $this->assertSame(1, $imp->faltantes);
        $this->assertFalse($imp->requiere_confirmacion);
        $this->assertSame(30, Empleado::count());
        $this->assertSame($imp->id, Empleado::where('numero_nomina', '000101')->value('no_vino_en_carga_id'));

        // si vuelve en la siguiente carga, se quita la marca
        $this->importar($this->csv($this->base()));
        $this->assertNull(Empleado::where('numero_nomina', '000101')->value('no_vino_en_carga_id'));
    }

    public function test_si_faltan_muchos_pide_confirmacion(): void
    {
        $this->importar($this->csv($this->base()));

        $imp = $this->importar($this->csv(array_slice($this->base(), 0, 10)), publicar: false);
        $this->assertTrue($imp->requiere_confirmacion);
        $this->assertSame(20, $imp->faltantes);

        try {
            app(ImportadorPlantilla::class)->publicar($imp);
            $this->fail('Debió pedir confirmación');
        } catch (RuntimeException) {
        }
        $this->assertSame(Importacion::REVISADA, $imp->fresh()->estado);
        $this->assertSame(0, Empleado::whereNotNull('no_vino_en_carga_id')->count());

        app(ImportadorPlantilla::class)->publicar($imp->fresh(), confirmado: true);
        $this->assertSame(20, Empleado::whereNotNull('no_vino_en_carga_id')->count());
        $this->assertSame(30, Empleado::count());
    }

    public function test_con_errores_no_publica_nada(): void
    {
        $this->importar($this->csv($this->base()));

        $filas = $this->base();
        $filas[0] = $this->empleado('101', 'Nombre Cambiado');
        $filas[] = $this->empleado('102', 'Repetido');            // número repetido
        $filas[] = $this->empleado('600', 'Fecha Mala', [3 => '31/02/2020']);

        $imp = $this->importar($this->csv($filas));

        $this->assertSame(Importacion::CON_ERRORES, $imp->estado);
        $this->assertCount(2, $imp->errores);
        $this->assertStringContainsString('repetido', $imp->errores[0]);
        $this->assertStringContainsString('fecha no válida', $imp->errores[1]);
        $this->assertSame('Empleado 1', Empleado::where('numero_nomina', '000101')->value('nombre'));
        $this->assertSame(0, \DB::table('empleados_staging')->count());
    }

    public function test_si_falta_una_columna_obligatoria_rechaza_el_archivo(): void
    {
        $encabezado = self::ENCABEZADO;
        $encabezado[3] = 'Antigüedad'; // ya no viene "Ingreso"

        $imp = $this->importar($this->csv($this->base(), $encabezado));

        $this->assertSame(Importacion::CON_ERRORES, $imp->estado);
        $this->assertStringContainsString('fecha_ingreso', $imp->errores[0]);
        $this->assertSame(0, Empleado::count());
    }

    public function test_lee_xlsx_con_fechas_y_numeros_de_excel(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'plantilla').'.xlsx';
        $this->archivos[] = $ruta;
        $w = new EscritorXlsx;
        $w->openToFile($ruta);
        $w->addRow(Row::fromValues(self::ENCABEZADO));
        $fila = $this->empleado('0', 'Desde Excel');
        $fila[1] = 77;                                       // número sin ceros
        $fila[3] = new \DateTimeImmutable('2021-07-01');      // celda de fecha
        $fila[13] = 32874;                                    // número de serie (1990-01-01)
        $fila[16] = 12345678901.0;                            // NSS guardado como número
        $w->addRow(Row::fromValues($fila));
        $w->close();

        $this->importar($ruta);

        $e = Empleado::first();
        $this->assertSame('000077', $e->numero_nomina);
        $this->assertSame('2021-07-01', $e->fecha_ingreso->format('Y-m-d'));
        $this->assertSame('1990-01-01', $e->fecha_nacimiento->format('Y-m-d'));
        $this->assertSame('12345678901', $e->nss);
    }

    public function test_fecha_con_el_formato_del_cliente_dia_mes_abreviado_y_anio_corto(): void
    {
        $this->importar($this->csv([
            $this->empleado('51', 'Formato Cliente', [3 => '10-mar-10', 13 => '16-AGO-75']),
            $this->empleado('52', 'Fin De Año', [3 => '31-dic-25', 13 => '1-ene-99']),
        ]));

        $this->assertSame('2010-03-10', Empleado::where('numero_nomina', '000051')->first()->fecha_ingreso->format('Y-m-d'));
        $this->assertSame('1975-08-16', Empleado::where('numero_nomina', '000051')->first()->fecha_nacimiento->format('Y-m-d'));
        $this->assertSame('2025-12-31', Empleado::where('numero_nomina', '000052')->first()->fecha_ingreso->format('Y-m-d'));
        $this->assertSame('1999-01-01', Empleado::where('numero_nomina', '000052')->first()->fecha_nacimiento->format('Y-m-d'));
    }

    public function test_csv_de_excel_en_windows_1252_con_punto_y_coma(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'plantilla').'.csv';
        $this->archivos[] = $ruta;
        $lineas = [implode(';', self::ENCABEZADO), implode(';', $this->empleado('42', 'José Núñez'))];
        file_put_contents($ruta, mb_convert_encoding(implode("\r\n", $lineas), 'Windows-1252', 'UTF-8'));

        $this->importar($ruta);

        $this->assertSame('José Núñez', Empleado::where('numero_nomina', '000042')->value('nombre'));
    }

    public function test_xlsx_con_celdas_formateadas_como_fecha_y_hora(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'plantilla').'.xlsx';
        $this->archivos[] = $ruta;
        $fecha = (new Style)->withFormat('dd/mm/yyyy');
        $hora = (new Style)->withFormat('[hh]:mm');
        $celdas = fn (array $valores, array $estilos) => new Row(array_map(
            fn ($v, $i) => Cell::fromValue($v, $estilos[$i] ?? null), $valores, array_keys($valores)));

        $w = new EscritorXlsx;
        $w->openToFile($ruta);
        $w->addRow(Row::fromValues(self::ENCABEZADO));
        $fila = $this->empleado('88', 'Fechas Reales');
        $fila[3] = new \DateTimeImmutable('2018-02-05');   // Ingreso con formato de fecha
        $fila[13] = new \DateTimeImmutable('1985-11-30');  // Nacimiento con formato de fecha
        $fila[4] = new \DateInterval('PT7H');               // Turno capturado como hora
        $w->addRow($celdas($fila, [3 => $fecha, 13 => $fecha, 4 => $hora]));
        $w->close();

        $imp = $this->importar($ruta);

        $this->assertSame(Importacion::PUBLICADA, $imp->estado, implode(' | ', $imp->errores ?? []));
        $e = Empleado::first();
        $this->assertSame('2018-02-05', $e->fecha_ingreso->format('Y-m-d'));
        $this->assertSame('1985-11-30', $e->fecha_nacimiento->format('Y-m-d'));
        $this->assertSame('07:00', $e->turno);
    }

    public function test_fechas_escritas_como_texto_con_mes_en_espanol(): void
    {
        $casos = [
            '16/Ago/75' => '1975-08-16', '5-ene-2019' => '2019-01-05', '01/Dic/99' => '1999-12-01',
            '3 septiembre 2001' => '2001-09-03', '16/08/75' => '1975-08-16', '9/3/19' => '2019-03-09',
            '15/03/2019' => '2019-03-15', '2019-03-15' => '2019-03-15', '30/Abr./05' => '2005-04-30',
        ];
        $filas = [];
        foreach (array_keys($casos) as $i => $texto) {
            $filas[] = $this->empleado((string) (700 + $i), "Caso {$i}", [13 => $texto]);
        }
        $imp = $this->importar($this->csv($filas));

        $this->assertSame(Importacion::PUBLICADA, $imp->estado, implode(' | ', $imp->errores ?? []));
        foreach (array_values($casos) as $i => $esperada) {
            $this->assertSame($esperada, Empleado::where('nombre', "Caso {$i}")->first()->fecha_nacimiento->format('Y-m-d'), array_keys($casos)[$i]);
        }

        $mala = $this->importar($this->csv([$this->empleado('800', 'Mala', [13 => '31/Feb/90'])]));
        $this->assertSame(Importacion::CON_ERRORES, $mala->estado);
    }
}
