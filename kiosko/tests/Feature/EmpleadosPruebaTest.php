<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\User;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmpleadosPruebaTest extends TestCase
{
    use RefreshDatabase;

    public function test_crea_solo_los_empleados_del_kiosco_tambien_en_produccion(): void
    {
        $this->app['env'] = 'production';
        $admin = User::create(['usuario' => 'prueba', 'name' => 'Admin real', 'password' => 'otra-clave-1', 'rol' => 'super_admin', 'activo' => true]);

        $this->artisan('kiosko:empleados-prueba')->assertSuccessful();
        $this->artisan('kiosko:empleados-prueba')->assertSuccessful();

        $this->assertSame(5, Empleado::count());
        $this->assertSame(['prueba'], User::pluck('usuario')->all());
        $this->assertSame('Admin real', $admin->fresh()->name);
    }

    public function test_se_niega_si_ya_hay_empleados_reales(): void
    {
        $this->seed(UsuarioPruebaSeeder::class);
        Empleado::where('numero_nomina', '111111')->update(['planta' => 'PLANTA REAL']);

        $this->artisan('kiosko:empleados-prueba')->assertFailed();

        $this->assertSame(5, Empleado::count());
    }
}
