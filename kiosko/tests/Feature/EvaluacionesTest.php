<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\EvaluacionDesempeno;
use App\Models\User;
use App\Support\Panel;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Evaluación de desempeño: el jefe la llena, el empleado la confirma y RH la imprime para firmar */
class EvaluacionesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00');
        $this->seed(UsuarioPruebaSeeder::class);
        // en el equipo de 333333: 111111 (1er turno) y una persona administrativa, que no se evalúa
        Empleado::create(['planta' => 'PRUEBA', 'numero_nomina' => '555555', 'nombre' => 'Ana Administrativa', 'turno' => 'Administrativo', 'clave_supervisor' => '333333', 'huella' => 'x5']);
    }

    private function entrar(string $numero): void
    {
        $this->postJson('/kiosko/api/salir');
        $this->postJson('/kiosko/api/entrar', ['numero' => $numero, 'nss' => str_repeat($numero[0], 11)])->assertOk();
    }

    private function id(string $numero): int
    {
        return Empleado::where('numero_nomina', $numero)->value('id');
    }

    private function completa(): array
    {
        return [
            'metas' => [['nombre' => 'Cumplir BTS', 'calif' => 1, 'comentario' => 'Siempre a tiempo'], ['nombre' => 'Calidad 100', 'calif' => 2], ['nombre' => '', 'calif' => null], ['nombre' => 'Orden y limpieza', 'calif' => 3]],
            'conductas' => collect(['A', 'B', 'C', 'D', 'E', 'F'])->mapWithKeys(fn ($k) => [$k => ['calif' => 2]])->all(),
            'desarrollo' => 'Curso de SMED',
            'comentario_final' => 'Buen año',
        ];
    }

    public function test_el_jefe_evalua_el_empleado_confirma_y_rh_imprime(): void
    {
        $this->entrar('333333');
        $this->getJson('/kiosko/api/yo')->assertJson(['por_evaluar' => 1]);
        $equipo = $this->getJson('/kiosko/api/evaluaciones/equipo')->assertOk()->assertJson(['anio' => 2026]);
        $this->assertSame(['Empleado Prueba'], array_column($equipo->json('personas'), 'nombre'));   // la administrativa no aparece
        $this->assertSame(['Cumplir BTS', 'Calidad 100'], $equipo->json('formato.metas_ejemplo'));   // solo ejemplos, no obligatorias
        $this->assertCount(6, $equipo->json('formato.conductas'));

        $e = $this->id('111111');
        // a medias: se guarda como borrador y dice qué falta
        $this->putJson("/kiosko/api/evaluaciones/equipo/{$e}", ['metas' => [['calif' => 1]]])->assertOk()
            ->assertJsonPath('evaluacion.estado', 'borrador')->assertJsonPath('evaluacion.faltantes.0', 'Ponerle nombre a la meta con calificación 1');
        $this->putJson("/kiosko/api/evaluaciones/equipo/{$e}", [])->assertJsonPath('evaluacion.faltantes.0', 'Escribir al menos una meta de su puesto');
        $this->postJson("/kiosko/api/evaluaciones/equipo/{$e}/enviar", ['metas' => [['calif' => 1]]])->assertStatus(422);
        // el empleado todavía no la ve
        $this->entrar('111111');
        $this->getJson('/kiosko/api/evaluaciones/mia')->assertJson(['evaluacion' => null, 'jefe' => 'Jefe Prueba']);
        $this->getJson('/kiosko/api/yo')->assertJson(['evaluacion' => 'pendiente']);   // sabe que le toca, sin ver el borrador

        // completa: promedios (1+2+3)/3 = 2 y 2; final 2
        $this->entrar('333333');
        $this->postJson("/kiosko/api/evaluaciones/equipo/{$e}/enviar", $this->completa())->assertOk()
            ->assertJson(['evaluacion' => ['folio' => 'EVA-00001', 'estado' => 'enviada', 'promedio_metas' => 2, 'promedio_conductas' => 2, 'promedio_final' => 2, 'final_nivel' => 'Muy bueno']]);
        $ev = EvaluacionDesempeno::first();
        $this->assertSame(['Cumplir BTS', 'Calidad 100', 'Orden y limpieza'], array_column($ev->metas, 'nombre'));
        // ya no se puede cambiar
        $this->putJson("/kiosko/api/evaluaciones/equipo/{$e}", $this->completa())->assertStatus(422);
        $this->getJson('/kiosko/api/yo')->assertJson(['por_evaluar' => 0]);

        // el empleado la lee y la confirma
        $this->entrar('111111');
        $this->getJson('/kiosko/api/yo')->assertJson(['evaluacion' => 'enviada', 'por_evaluar' => null]);
        $this->getJson('/kiosko/api/evaluaciones/mia')->assertJson(['evaluacion' => ['folio' => 'EVA-00001', 'evaluador' => 'Jefe Prueba', 'desarrollo' => 'Curso de SMED']]);
        $this->postJson('/kiosko/api/evaluaciones/mia/confirmar')->assertOk()->assertJsonPath('evaluacion.estado', 'confirmada');
        $this->postJson('/kiosko/api/evaluaciones/mia/confirmar')->assertStatus(422);

        // RH: avance, ventana de impresión con el formato lleno y marcar impresa
        $this->postJson('/kiosko/api/salir');
        $rh = User::create(['name' => 'Laura RH', 'usuario' => 'laura', 'password' => 'secreta123', 'rol' => Panel::ADMIN_RH, 'secciones' => ['evaluaciones']]);
        $r = $this->actingAs($rh)->getJson('/admin/api/evaluaciones')->assertOk()
            ->assertJson(['anio' => 2026, 'resumen' => ['por_imprimir' => 1, 'por_confirmar' => 0]]);
        $this->assertSame('confirmada', $r->json('evaluaciones.0.estado'));
        $this->get('/admin/evaluaciones/imprimir?ids='.$ev->id)->assertOk()
            ->assertSee('Empleado Prueba')->assertSee('Cumplir BTS')->assertSee('Orden y limpieza')->assertSee('Curso de SMED')
            ->assertSee('Actuar con integridad')->assertSee('Jefe Prueba')->assertSee('Firma del gerente');
        $this->postJson('/admin/api/evaluaciones/impresas', ['ids' => [$ev->id]])->assertOk()->assertJson(['impresas' => 1]);
        $this->assertSame('impresa', $ev->fresh()->estado);
    }

    public function test_rh_descarga_el_word_del_cliente_ya_lleno(): void
    {
        $this->entrar('333333');
        $e = $this->id('111111');
        $this->postJson("/kiosko/api/evaluaciones/equipo/{$e}/enviar", $this->completa())->assertOk();
        $ev = EvaluacionDesempeno::first();
        $this->postJson('/kiosko/api/salir');
        $rh = User::create(['name' => 'Laura RH', 'usuario' => 'laura', 'password' => 'secreta123', 'rol' => Panel::ADMIN_RH, 'secciones' => ['evaluaciones']]);

        // sin plantilla: el panel usa la hoja imprimible
        config(['kiosko.evaluacion.plantilla_word' => sys_get_temp_dir().'/no-existe.docx']);
        $this->actingAs($rh)->getJson('/admin/api/evaluaciones')->assertJson(['word' => false]);
        $this->get('/admin/evaluaciones/word?ids='.$ev->id)->assertNotFound();

        config(['kiosko.evaluacion.plantilla_word' => $plantilla = $this->plantillaDePrueba()]);
        $this->getJson('/admin/api/evaluaciones')->assertJson(['word' => true]);
        $r = $this->get('/admin/evaluaciones/word?ids='.$ev->id)->assertOk();
        $this->assertStringContainsString('Evaluacion 2026 111111 Empleado Prueba.docx', $r->headers->get('content-disposition'));
        $zip = new \ZipArchive;
        $zip->open($r->getFile()->getPathname());
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        unlink($plantilla);

        $this->assertStringContainsString('Empleado Prueba ', $xml);   // en lugar de las rayitas
        $this->assertStringContainsString('>2026<', $xml);
        $this->assertSame(['1', '2', '3', '2', '2', '2', '2', '2', '2'], preg_match_all('/<w:result w:val="(\d)"\/>/', $xml, $m) ? $m[1] : []);
        $this->assertStringContainsString('Siempre a tiempo', $xml);
        $this->assertStringContainsString('Orden y limpieza', $xml);
        $this->assertStringContainsString('2,00 (Muy bueno)', $xml);
        $this->assertStringContainsString('Curso de SMED', $xml);
        $this->assertStringContainsString('Jefe Prueba', $xml);
        $this->assertStringNotContainsString('___', $xml);
        // el número elegido va resaltado y el XML sigue siendo válido para Word
        $this->assertMatchesRegularExpression('/<w:highlight w:val="yellow"\/><\/w:rPr><w:t xml:space="preserve">\(1\)/', $xml);
        $this->assertNotFalse((new \DOMDocument)->loadXML($xml));
    }

    /** Un .docx mínimo con la misma forma que el formato del cliente (el real no va en el repo) */
    private function plantillaDePrueba(): string
    {
        $t = fn (string $s, string $extra = '') => '<w:r><w:rPr><w:rFonts w:ascii="Arial"/>'.$extra.'<w:sz w:val="18"/></w:rPr><w:t xml:space="preserve">'.$s.'</w:t></w:r>';
        $p = fn (string ...$runs) => '<w:p>'.implode('', $runs).'</w:p>';
        $tc = fn (string ...$ps) => '<w:tc>'.implode('', $ps ?: [$p()]).'</w:tc>';
        $lista = '<w:r><w:fldChar w:fldCharType="begin"><w:ffData><w:ddList><w:listEntry w:val="Seleccionar"/><w:listEntry w:val="1"/><w:listEntry w:val="2"/><w:listEntry w:val="3"/><w:listEntry w:val="4"/><w:listEntry w:val="5"/></w:ddList></w:ffData></w:fldChar></w:r><w:r><w:instrText> FORMDROPDOWN </w:instrText></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r>';
        $califs = $p($lista, $t('    (1) (2) '), $t('(3', '<w:highlight w:val="yellow"/>'), $t(') (4) (5)'));
        $metas = '';
        foreach (['Cumplier BTS', 'Clida 100', '', '', ''] as $nombre) {
            $metas .= '<w:tr>'.$tc($p($nombre ? $t($nombre) : '')).$tc($califs, $p($t('Comentarios: '), $t(':', '<w:b/>'), $t(' '))).'</w:tr>';
        }
        $conductas = str_repeat('<w:tr>'.$tc($p($t('Conducta'))).$tc($califs, $p($t('Comentarios: '))).'</w:tr>', 6);
        $body = $p($t('Nombre: _______________ '), $t('Puesto: '), $t('__________   '), $t('Año:'), $t('2025', '<w:u w:val="single"/>'), $t('__'), $t('Numero Emplado:'), $t('_____________'))
            .'<w:tbl>'.$metas.'</w:tbl>'
            .$p($t('Evaluación (Secciones I ): '), $t('Promedio'), $t(' :  _______'))
            .'<w:tbl>'.$conductas.'</w:tbl>'
            .$p($t('Evaluación (Secciones II): '), $t('Promedio'), $t(' :  _______'))
            .'<w:tbl><w:tr>'.$tc($p($t('Habilidades específicas que le hagan falta'))).'</w:tr><w:tr>'.$tc($p($t('j'))).'</w:tr></w:tbl>'
            .'<w:tbl><w:tr>'.$tc($p($t('Calificación Final Promedio'), $t(':   '), $t('(1) '), $t('(2', '<w:highlight w:val="yellow"/>'), $t(') (3) (4) (5)'))).'</w:tr>'
            .'<w:tr>'.$tc($p($t('Com', '<w:b/>'), $t('entarios: ', '<w:b/>'))).'</w:tr>'
            .'<w:tr>'.$tc($p($t('Nombre:  ', '<w:b/>'))).$tc($p($t('Puesto:   ', '<w:b/>'))).$tc($p($t('Supervisor Inmediato: ', '<w:b/>'))).$tc($p($t('Fecha:   ', '<w:b/>'))).'</w:tr>'
            .'<w:tr>'.$tc($p($t('Num Empleado:      ', '<w:b/>'))).$tc().$tc().$tc().'</w:tr></w:tbl>';
        $ruta = tempnam(sys_get_temp_dir(), 'plantilla').'.docx';
        $zip = new \ZipArchive;
        $zip->open($ruta, \ZipArchive::CREATE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'</w:body></w:document>');
        $zip->close();

        return $ruta;
    }

    public function test_solo_su_equipo_y_sin_administrativos(): void
    {
        $this->entrar('444444');   // jefe de 222222, no de 111111
        $this->getJson('/kiosko/api/evaluaciones/equipo/'.$this->id('111111'))->assertForbidden();
        $this->putJson('/kiosko/api/evaluaciones/equipo/'.$this->id('111111'), $this->completa())->assertForbidden();

        $this->entrar('333333');
        $this->getJson('/kiosko/api/evaluaciones/equipo/'.$this->id('555555'))->assertForbidden();   // administrativa
        $this->getJson('/kiosko/api/yo')->assertJson(['evaluacion' => null]);   // sin jefe: a nadie le toca evaluarlo

        $this->entrar('111111');   // sin gente a cargo
        $this->getJson('/kiosko/api/evaluaciones/equipo')->assertOk()->assertJsonCount(0, 'personas');
        $this->getJson('/kiosko/api/yo')->assertJson(['por_evaluar' => null]);

        $sin = User::create(['name' => 'Otro', 'usuario' => 'otro', 'password' => 'secreta123', 'rol' => Panel::ADMIN_RH, 'secciones' => ['cartas']]);
        $this->postJson('/kiosko/api/salir');
        $this->actingAs($sin)->getJson('/admin/api/evaluaciones')->assertForbidden();
    }
}
