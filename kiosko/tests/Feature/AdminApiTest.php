<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Importacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'Super Prueba', 'usuario' => 'super', 'password' => 'secreta123', 'rol' => 'super_admin']));
    }

    private function archivo(string $contenido, string $nombre = 'plantilla.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, $contenido);
    }

    private function subir(string $contenido): TestResponse
    {
        return $this->post('/admin/api/importaciones', ['archivo' => $this->archivo($contenido)], ['Accept' => 'application/json']);
    }

    public function test_subir_revisar_y_publicar(): void
    {
        $this->subir("NúmeroNom,Nombre,Ingreso,Puesto\n101,Ana Ruiz,15/03/2019,Operadora\n102,Luis Paz,01/06/2020,Técnico\n")
            ->assertCreated()->assertJson(['estado' => 'revisada', 'nuevos' => 2])
            ->assertJsonPath('vista_previa.nuevos.0.nombre', 'Ana Ruiz');

        $this->assertSame(0, Empleado::count()); // revisar no publica
        $id = Importacion::latest('id')->value('id');
        $this->postJson("/admin/api/importaciones/{$id}/publicar")->assertOk()->assertJson(['estado' => 'publicada']);
        $this->assertSame(2, Empleado::count());

        $this->getJson('/admin/api/importaciones')->assertOk()->assertJsonCount(1)->assertJsonPath('0.estado', 'publicada');
    }

    public function test_vista_previa_muestra_los_cambios_y_oculta_el_nss(): void
    {
        $this->subir("NúmeroNom,Nombre,Ingreso,Puesto,NSS\n101,Ana Ruiz,15/03/2019,Operadora,12345678901\n");
        $this->postJson('/admin/api/importaciones/1/publicar');

        $r = $this->subir("NúmeroNom,Nombre,Ingreso,Puesto,NSS\n101,Ana Ruiz,15/03/2019,Líder,12345678999\n")->assertCreated();
        $campos = collect($r->json('vista_previa.cambios.0.campos'))->keyBy('campo');
        $this->assertSame(['Operadora', 'Líder'], [$campos['puesto']['antes'], $campos['puesto']['despues']]);
        $this->assertTrue($campos['nss']['oculto']);
        $this->assertNull($campos['nss']['antes']);
    }

    public function test_archivo_con_errores_y_formato_no_admitido(): void
    {
        $this->subir("Nombre,Puesto\nAna,Operadora\n")->assertCreated()->assertJson(['estado' => 'con_errores'])
            ->assertJsonPath('errores.0', fn ($e) => str_contains($e, 'Faltan columnas obligatorias'));

        $this->post('/admin/api/importaciones', ['archivo' => $this->archivo('x', 'plantilla.pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('message', 'El archivo debe ser .xlsx o .csv.');
    }

    public function test_descartar_no_toca_nada(): void
    {
        $this->subir("NúmeroNom,Nombre,Ingreso\n101,Ana Ruiz,15/03/2019\n");
        $this->postJson('/admin/api/importaciones/1/descartar')->assertOk()->assertJson(['estado' => 'descartada']);
        $this->postJson('/admin/api/importaciones/1/publicar')->assertStatus(422);
        $this->assertSame(0, Empleado::count());
    }

    public function test_lista_y_busqueda_de_empleados(): void
    {
        $this->subir("NúmeroNom,Nombre,Ingreso,Puesto,Seccion\n101,Ana Ruiz,15/03/2019,Operadora,Ensamble\n102,Luis Paz,01/06/2020,Técnico,Mantenimiento\n");
        $this->postJson('/admin/api/importaciones/1/publicar');

        $this->getJson('/admin/api/empleados')->assertOk()->assertJson(['total_plantilla' => 2, 'total' => 2]);
        $this->getJson('/admin/api/empleados?q=manten')->assertJson(['total' => 1])->assertJsonPath('empleados.0.datos.nombre', 'Luis Paz');
        $this->getJson('/admin/api/empleados?q=000101')->assertJson(['total' => 1]);
        $this->getJson('/admin/api/empleados?q=%25')->assertJson(['total' => 0]);
    }

    public function test_detalle_trae_todos_los_campos_con_rfc_y_nss_enmascarados(): void
    {
        $this->subir("Planta,NúmeroNom,Nombre,Ingreso,Turno,Categoria,Puesto,Clave Supervisor,Nombre Supervisor,Centro de costos,Product Line,Seccion,R.F.C.,Nacimiento,Género,Teléfono,# de Seguro Social,Calle,Número Exterior,Teléfono,Colonia,C. Posta\n"
            ."PLANTA1,101,Ana Ruiz,15/03/2019,1er turno,Sindicalizado,Operadora,3310,Patricia Navarro,CC-410,Clusters,Ensamble,GALM900101AB1,01/01/1990,F,4421234567,12345678901,Av. Uno,742,4427654321,Centro,76000\n");
        $this->postJson('/admin/api/importaciones/1/publicar');

        $d = $this->getJson('/admin/api/empleados/1')->assertOk()->json('datos');
        $this->assertCount(22, $d);
        $this->assertSame('•••••••••1AB1', $d['rfc']);
        $this->assertStringEndsWith('8901', $d['nss']);
        $this->assertStringNotContainsString('1234567', $d['nss']);
        $this->assertSame('76000', $d['codigo_postal']);
        $this->assertSame('4427654321', $d['telefono_2']);
        $this->assertSame('1990-01-01', $d['fecha_nacimiento']);
    }
}
