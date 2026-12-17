<?php

namespace Tests\Feature;

use App\Services\Prenomina;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Support\PdfPrenominaFalso;
use Tests\TestCase;

/** Prenómina semanal: el kiosco lee el PDF de la carpeta y a cada quien le muestra solo sus días. */
class PrenominaTest extends TestCase
{
    use RefreshDatabase;

    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UsuarioPruebaSeeder::class);
        $this->carpeta = storage_path('framework/testing/prenomina-'.uniqid());
        File::ensureDirectoryExists($this->carpeta);
        config(['kiosko.prenomina.carpeta' => $this->carpeta, 'kiosko.prenomina.semanas' => 4, 'cache.default' => 'array']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);
        parent::tearDown();
    }

    private function entrar(string $numero): void
    {
        $this->postJson('/kiosko/api/salir');
        $this->postJson('/kiosko/api/entrar', ['numero' => $numero, 'nss' => str_repeat($numero[0], 11)])->assertOk();
    }

    /** Una semana normal: lunes a viernes 06:00–15:30 con 9 horas, fin de semana descanso */
    private function semana(array $cambios = []): array
    {
        $dias = [];
        foreach (range(1, 7) as $iso) {
            $dias[$iso] = $iso <= 5 ? ['entrada' => '06:00', 'salida' => '15:30', 'ordinarias' => 9] : ['descanso' => true];
        }

        return array_replace($dias, $cambios);
    }

    public function test_muestra_solo_sus_dias_con_totales(): void
    {
        PdfPrenominaFalso::crear("{$this->carpeta}/Prenomina P50.PDF", '2026-11-30', [
            ['supervisor' => 'Jefe Uno', 'turno' => 'Primer Turno', 'numero' => '222222', 'nombre' => 'Otra Persona, Que No Debe Salir', 'dias' => $this->semana()],
            ['numero' => '111111', 'nombre' => 'Prueba, Empleado', 'dias' => $this->semana([
                2 => ['entrada' => '06:12', 'salida' => '15:30', 'incidencia' => 'RE', 'ordinarias' => 8.8],
                4 => ['entrada' => '06:00', 'salida' => '19:00', 'ordinarias' => 9, 'extra' => 3.5, 'extra_pago' => 3, 'dobles' => 3],
                5 => ['incidencia' => 'VAC'],
                6 => ['descanso' => true, 'entrada' => '07:00', 'salida' => '13:00', 'extra' => 6, 'extra_pago' => 6, 'dobles' => 3, 'triples' => 3],
            ])],
        ]);

        $this->entrar('111111');
        $r = $this->getJson('/kiosko/api/prenomina')->assertOk()
            ->assertJsonPath('semana', ['inicio' => '2026-11-30', 'fin' => '2026-12-06'])
            ->assertJsonPath('encontrado', true)
            ->assertJsonCount(7, 'dias')
            ->assertJsonPath('dias.0', ['fecha' => '2026-11-30', 'descanso' => false, 'entrada' => '06:00', 'salida' => '15:30', 'incidencia' => null, 'ordinarias' => 9, 'extra' => null, 'extra_pago' => null, 'dobles' => null, 'triples' => null])
            ->assertJsonPath('dias.1.incidencia', 'RE')
            ->assertJsonPath('dias.4.incidencia', 'VAC')
            ->assertJsonPath('dias.4.ordinarias', null)
            ->assertJsonPath('dias.5.descanso', true)
            ->assertJsonPath('dias.5.triples', 3)
            ->assertJsonPath('totales', ['ordinarias' => 35.8, 'extra' => 9.5, 'extra_pago' => 9, 'dobles' => 6, 'triples' => 3])
            ->assertJsonPath('incidencias', ['RE' => 'Retardo', 'VAC' => 'Vacaciones']);

        // nada de la otra persona, ni el nombre de nadie
        $this->assertStringNotContainsString('Otra Persona', $r->getContent());
        $this->assertStringNotContainsString('222222', $r->getContent());
        $this->assertStringNotContainsString('Prueba, Empleado', $r->getContent());
    }

    public function test_sigue_en_la_otra_pagina_y_junta_si_sale_dos_veces(): void
    {
        // 111111 se parte entre dos páginas; 333333 sale con dos supervisores (cambió a media semana)
        PdfPrenominaFalso::crear("{$this->carpeta}/semana.pdf", '2026-11-30', [
            ['supervisor' => 'Jefe Uno', 'turno' => 'Primer Turno', 'numero' => '111111', 'nombre' => 'A, B', 'dias' => $this->semana()],
            ['numero' => '333333', 'nombre' => 'C, D', 'dias' => [1 => ['incidencia' => 'BAJ'], 2 => ['incidencia' => 'BAJ'], 3 => ['incidencia' => 'BAJ']]],
            ['supervisor' => 'Jefe Dos', 'turno' => 'Segundo Turno', 'numero' => '333333', 'nombre' => 'C, D', 'dias' => [
                4 => ['entrada' => '14:00', 'salida' => '23:30', 'ordinarias' => 9], 5 => ['entrada' => '14:00', 'salida' => '23:30', 'ordinarias' => 9], 6 => ['descanso' => true], 7 => ['descanso' => true]]],
        ], renglonesPorPagina: 10, comprimir: false);

        $this->entrar('111111');
        $this->getJson('/kiosko/api/prenomina')->assertJsonCount(7, 'dias')->assertJsonPath('totales.ordinarias', 45);
        $this->entrar('333333');
        $dias = $this->getJson('/kiosko/api/prenomina')->assertJsonCount(7, 'dias')->assertJsonPath('totales.ordinarias', 18)->json('dias');
        $this->assertSame(['2026-11-30', '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06'], array_column($dias, 'fecha'));
        $this->assertSame('BAJ', $dias[0]['incidencia']);
    }

    public function test_la_semana_mas_reciente_y_puede_ver_las_anteriores(): void
    {
        foreach (['2026-11-16', '2026-11-23', '2026-11-30', '2026-11-09', '2026-11-02'] as $i => $lunes) {
            PdfPrenominaFalso::crear("{$this->carpeta}/p{$i}.pdf", $lunes, [['supervisor' => 'J', 'turno' => 'T', 'numero' => '111111', 'nombre' => 'A, B', 'dias' => $this->semana([1 => ['entrada' => '06:00', 'salida' => '15:30', 'ordinarias' => $i + 1]])]]);
        }
        file_put_contents("{$this->carpeta}/no-es-pdf.pdf", 'hola');
        file_put_contents("{$this->carpeta}/notas.txt", 'hola');

        $this->entrar('111111');
        // solo las 4 más recientes, de la más nueva a la más vieja; el archivo dañado se ignora
        $this->getJson('/kiosko/api/prenomina')
            ->assertJsonPath('semana.inicio', '2026-11-30')
            ->assertJsonPath('semanas', [
                ['inicio' => '2026-11-30', 'fin' => '2026-12-06'], ['inicio' => '2026-11-23', 'fin' => '2026-11-29'],
                ['inicio' => '2026-11-16', 'fin' => '2026-11-22'], ['inicio' => '2026-11-09', 'fin' => '2026-11-15'],
            ])
            ->assertJsonPath('dias.0.ordinarias', 3);
        $this->getJson('/kiosko/api/prenomina?semana=2026-11-16')->assertJsonPath('semana.inicio', '2026-11-16')->assertJsonPath('dias.0.ordinarias', 1);
        // una semana que no está: no inventa nada
        $this->getJson('/kiosko/api/prenomina?semana=2026-11-02')->assertJsonPath('semana', null)->assertJsonPath('dias', []);
        $this->getJson('/kiosko/api/prenomina?semana=ayer')->assertStatus(422);
    }

    public function test_sin_archivos_o_si_no_aparece(): void
    {
        $this->entrar('111111');
        $this->getJson('/kiosko/api/prenomina')->assertOk()->assertJsonPath('semanas', [])->assertJsonPath('semana', null)->assertJsonPath('encontrado', false);

        config(['kiosko.prenomina.carpeta' => $this->carpeta.'/no-existe']);
        $this->getJson('/kiosko/api/prenomina')->assertOk()->assertJsonPath('semanas', []);

        config(['kiosko.prenomina.carpeta' => $this->carpeta]);
        PdfPrenominaFalso::crear("{$this->carpeta}/semana.pdf", '2026-11-30', [['supervisor' => 'J', 'turno' => 'T', 'numero' => '222222', 'nombre' => 'A, B', 'dias' => $this->semana()]]);
        $this->getJson('/kiosko/api/prenomina')->assertJsonPath('semana.inicio', '2026-11-30')->assertJsonPath('encontrado', false)->assertJsonPath('dias', []);
    }

    public function test_el_numero_se_compara_sin_ceros_a_la_izquierda_y_pide_sesion(): void
    {
        $this->assertSame('33443', Prenomina::numero('033443'));
        $this->assertSame('33443', Prenomina::numero(' 33443 '));
        $this->getJson('/kiosko/api/prenomina')->assertStatus(401);
    }
}
