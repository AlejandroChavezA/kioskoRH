<?php

namespace Tests\Feature;

use App\Services\Vacaciones;
use App\Support\Turnos;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** Calendario Visteon 2027 cargado en config/kiosko.php */
class CalendarioVacacionesTest extends TestCase
{
    public function test_trae_los_festivos_de_ley_y_visteon_de_2027_sin_los_de_eua(): void
    {
        $festivos = config('kiosko.vacaciones.festivos');

        foreach (['2027-01-01', '2027-02-01', '2027-03-15', '2027-05-01', '2027-09-16', '2027-11-15', '2027-12-25'] as $deLey) {
            $this->assertArrayHasKey($deLey, $festivos, "Falta el festivo de ley {$deLey}");
        }
        foreach (['2027-03-26', '2027-12-23', '2027-12-24', '2027-12-31'] as $visteon) {
            $this->assertArrayHasKey($visteon, $festivos, "Falta el festivo Visteon {$visteon}");
        }
        foreach (['2027-01-18', '2027-05-31', '2027-07-05', '2027-11-25'] as $eua) {
            $this->assertArrayNotHasKey($eua, $festivos, "{$eua} es festivo de EUA: en la planta se trabaja");
        }
        $this->assertSame([], config('kiosko.vacaciones.bloqueados'));
    }

    public function test_navidad_2026_descuenta_solo_los_dias_laborales(): void
    {
        $lv = [1, 2, 3, 4, 5];
        // del lunes 21 al sábado 26: 23, 24 y 25 son festivos y el sábado no se trabaja → se descuentan 21 y 22
        $r = app(Vacaciones::class)->contar(CarbonImmutable::parse('2026-12-21'), CarbonImmutable::parse('2026-12-26'), $lv);
        $this->assertSame(2, $r['dias']);

        // del lunes 28 al jueves 31: el 31 es festivo; regresa el lunes 4 de enero (el 1 es Año Nuevo, luego fin de semana)
        $r = app(Vacaciones::class)->contar(CarbonImmutable::parse('2026-12-28'), CarbonImmutable::parse('2026-12-31'), $lv);
        $this->assertSame(3, $r['dias']);
        $this->assertSame('2027-01-04', $r['regreso']->format('Y-m-d'));
    }

    public function test_turnos_de_fin_de_semana(): void
    {
        $semana = [CarbonImmutable::parse('2027-01-04'), CarbonImmutable::parse('2027-01-10')]; // lunes a domingo

        // 4to turno: viernes, sábado y domingo → 3 días; regresa el viernes 15
        $r = app(Vacaciones::class)->contar(...$semana, laborables: Turnos::de('4to turno')['dias']);
        $this->assertSame(3, $r['dias']);
        $this->assertSame('2027-01-15', $r['regreso']->format('Y-m-d'));

        // 5to turno: viernes, sábado, domingo y lunes → 4 días; regresa el lunes 11
        $r = app(Vacaciones::class)->contar(...$semana, laborables: Turnos::de('5to turno')['dias']);
        $this->assertSame(4, $r['dias']);
        $this->assertSame('2027-01-11', $r['regreso']->format('Y-m-d'));

        // 3er turno: lunes a viernes, como lo vive el empleado (en el sistema aparece de martes a sábado)
        $this->assertSame([1, 2, 3, 4, 5], Turnos::de('3er turno')['dias']);
    }

    public function test_reconoce_como_viene_escrito_el_turno(): void
    {
        foreach (['1er turno' => '1', 'Turno 2' => '2', '3' => '3', 'TERCER TURNO' => '3', '4TO' => '4', 'Quinto turno' => '5',
            '6to turno' => '6', 'Administrativo' => '6', 'ADMINISTRATIVO' => '6'] as $texto => $clave) {
            $this->assertSame($clave, Turnos::clave($texto), $texto);
        }
        foreach (['', null, 'Turno 9', 'Mixto'] as $texto) {
            $this->assertNull(Turnos::clave($texto));
        }
        // sin turno reconocido: lunes a viernes
        $this->assertSame([1, 2, 3, 4, 5], Turnos::de('Mixto')['dias']);
        $this->assertNull(Turnos::de('Mixto')['nombre']);
    }
}
