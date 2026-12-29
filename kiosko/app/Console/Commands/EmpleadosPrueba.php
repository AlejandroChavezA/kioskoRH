<?php

namespace App\Console\Commands;

use App\Models\Empleado;
use Database\Seeders\UsuarioPruebaSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Crea solo los cinco empleados de prueba del kiosco (planta PRUEBA), sin usuarios del panel, para probar un servidor
 * recién instalado. Sus claves son públicas: se niega si ya hay empleados reales.
 */
class EmpleadosPrueba extends Command
{
    protected $signature = 'kiosko:empleados-prueba';

    protected $description = 'Crea los empleados de prueba del kiosco (sin usuarios del panel); solo antes de cargar empleados reales';

    public function handle(UsuarioPruebaSeeder $seeder): int
    {
        if (Empleado::where('planta', '!=', 'PRUEBA')->exists()) {
            $this->error('Ya hay empleados reales cargados. Los de prueba tienen claves públicas y no se pueden crear aquí.');

            return self::FAILURE;
        }

        DB::transaction(fn () => $seeder->empleados());

        $this->info('Listo. En el kiosco, el NSS es el mismo dígito 11 veces:');
        $this->table(['Número', 'Para probar'], [
            ['111111', 'Empleado con 9,5 días de vacaciones'],
            ['222222', 'Empleado con medio día: permiso sin goce'],
            ['333333', 'Jefe de 111111'],
            ['444444', 'Jefe de 222222 y 555555'],
            ['555555', 'Perfil caseta'],
        ]);
        $this->warn('Quítalos antes de cargar empleados reales (guía de IIS, paso 10).');

        return self::SUCCESS;
    }
}
