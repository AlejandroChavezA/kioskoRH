<?php

namespace Database\Seeders;

use App\Models\AccesoKiosco;
use App\Models\Empleado;
use App\Models\User;
use App\Services\Importacion\Normalizador;
use App\Support\Panel;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Usuarios de prueba (solo desarrollo):
 * - Kiosco. El número y el NSS repiten el mismo dígito (NSS de 11 dígitos):
 *     111111 / 11111111111 sin gente a cargo (su jefe es 333333)
 *     222222 / 22222222222 sin gente a cargo (su jefe es 444444)
 *     333333 / 33333333333 con gente a cargo
 *     444444 / 44444444444 con gente a cargo
 * - Panel: "prueba" / 11111111 (super admin) y "rh.prueba" / 11111111 (Admin RH con Vacaciones, Cartas, Empleados, Comunicados, Votaciones y Evaluaciones).
 * Solo para desarrollo: se niega a correr en producción.
 * Van en la planta "PRUEBA" para que las importaciones de la plantilla real no los toquen ni los cuenten como faltantes.
 *
 *   php artisan db:seed --class=UsuarioPruebaSeeder
 */
class UsuarioPruebaSeeder extends Seeder
{
    /** dígito => [nombre, puesto, dígito del jefe] */
    private const KIOSCO = [
        '1' => ['Empleado Prueba', 'Operador de producción', '3'],
        '2' => ['Empleado Prueba Dos', 'Analista administrativo', '4'],
        '3' => ['Jefe Prueba', 'Supervisor de producción', null],
        '4' => ['Jefe Prueba Dos', 'Gerente de área', null],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Los usuarios de prueba no se crean en producción.');
        }

        $largo = max(6, config('importacion.digitos_numero_nomina'));
        $numero = fn (string $d) => str_repeat($d, $largo);
        $normalizador = new Normalizador(config('importacion'));

        foreach (self::KIOSCO as $d => [$nombre, $puesto, $jefe]) {
            $valores = array_merge(array_fill_keys(config('importacion.columnas'), null), [
                'planta' => 'PRUEBA',
                'numero_nomina' => $numero($d),
                'nombre' => $nombre,
                'fecha_ingreso' => '2020-01-01',
                'turno' => '1er turno',
                'puesto' => $puesto,
                'seccion' => 'Pruebas',
                'nss' => str_repeat($d, 11),
                'clave_supervisor' => $jefe ? $numero($jefe) : null,
                'nombre_supervisor' => $jefe ? self::KIOSCO[$jefe][0] : null,
            ]);

            $empleado = Empleado::updateOrCreate(
                ['planta' => 'PRUEBA', 'numero_nomina' => $valores['numero_nomina']],
                $valores + ['huella' => $normalizador->huella($valores), 'no_vino_en_carga_id' => null],
            );

            // sin bloqueos pendientes de pruebas anteriores
            AccesoKiosco::updateOrCreate(['empleado_id' => $empleado->id], ['intentos_fallidos' => 0, 'bloqueado_hasta' => null]);
        }

        User::updateOrCreate(['usuario' => 'prueba'], [
            'name' => 'Super Admin Prueba', 'password' => '11111111', 'rol' => Panel::SUPER_ADMIN, 'secciones' => null, 'activo' => true,
        ]);
        User::updateOrCreate(['usuario' => 'rh.prueba'], [
            'name' => 'Admin RH Prueba', 'password' => '11111111', 'rol' => Panel::ADMIN_RH, 'secciones' => ['vacaciones', 'cartas', 'empleados', 'comunicados', 'votos', 'evaluaciones'], 'activo' => true,
        ]);

        $this->command?->info('Kiosco (número / NSS): 111111 / 11111111111 y 222222 / 22222222222 sin gente a cargo; 333333 y 444444 (NSS con el mismo dígito) con gente a cargo.');
        $this->command?->info('Panel: prueba / 11111111 (super admin), rh.prueba / 11111111 (Admin RH).');
    }
}
