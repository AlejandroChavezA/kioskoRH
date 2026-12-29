<?php

namespace Database\Seeders;

use App\Models\AccesoKiosco;
use App\Models\Empleado;
use App\Models\PersonalCaseta;
use App\Models\User;
use App\Services\Importacion\Normalizador;
use App\Support\Panel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Usuarios de prueba (solo desarrollo):
 * - Kiosco. El número y el NSS repiten el mismo dígito (NSS de 11 dígitos):
 *     111111 / 11111111111 sin gente a cargo (su jefe es 333333)
 *     222222 / 22222222222 sin gente a cargo (su jefe es 444444)
 *     333333 / 33333333333 con gente a cargo
 *     444444 / 44444444444 con gente a cargo
 * - Saldo de vacaciones con decimales, como en el archivo de nómina (SALDOS): 222222 tiene medio día,
 *   para probar el permiso sin goce de sueldo cuando no alcanzan los días.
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
        '5' => ['Caseta Prueba', 'Guardia de caseta', '4'],   // perfil caseta
    ];

    /** los que tienen el perfil caseta en el kiosco */
    public const CASETA = ['5'];

    /** dígito => saldo de vacaciones (días, con decimales como en nómina) */
    public const SALDOS = ['1' => 9.5, '2' => 0.5, '3' => 5.5, '4' => 12.5, '5' => 6.0];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Los usuarios de prueba no se crean en producción.');
        }

        $this->empleados();
        $this->panel();

        $this->command?->info('Kiosco (número / NSS): 111111 / 11111111111 y 222222 / 22222222222 sin gente a cargo; 333333 y 444444 (NSS con el mismo dígito) con gente a cargo.');
        $this->command?->info('Caseta: 555555 / 55555555555 (perfil caseta; su jefe es 444444).');
        $this->command?->info('Saldos de vacaciones: 111111 9,5 días; 222222 0,5 (para probar el permiso sin goce); 333333 5,5; 444444 12,5; 555555 6.');
        $this->command?->info('Panel: prueba / 11111111 (super admin), rh.prueba / 11111111 (Admin RH).');
    }

    /** Solo los empleados del kiosco; también lo usa `php artisan kiosko:empleados-prueba` */
    public function empleados(): void
    {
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

            // saldo propio de la planta PRUEBA: las cargas del archivo de saldos solo reemplazan las plantas que traen
            $saldo = ['planta' => 'PRUEBA', 'numero_nomina' => $numero($d), 'nombre' => $nombre, 'saldo' => self::SALDOS[$d]];
            DB::table('saldos_vacaciones')->updateOrInsert(
                ['planta' => 'PRUEBA', 'numero_nomina' => $numero($d)],
                $saldo + ['huella' => hash('sha256', json_encode($saldo)), 'importacion_id' => null, 'created_at' => now(), 'updated_at' => now()],
            );
        }

        foreach (self::CASETA as $d) {
            PersonalCaseta::firstOrCreate(['empleado_id' => Empleado::where('planta', 'PRUEBA')->where('numero_nomina', $numero($d))->value('id')]);
        }
    }

    /** Los del panel, con contraseña pública: nunca en producción */
    private function panel(): void
    {
        User::updateOrCreate(['usuario' => 'prueba'], [
            'name' => 'Super Admin Prueba', 'password' => '11111111', 'rol' => Panel::SUPER_ADMIN, 'secciones' => null, 'activo' => true,
        ]);
        User::updateOrCreate(['usuario' => 'rh.prueba'], [
            'name' => 'Admin RH Prueba', 'password' => '11111111', 'rol' => Panel::ADMIN_RH, 'secciones' => ['vacaciones', 'reportes', 'cartas', 'datos', 'gafetes', 'empleados', 'comunicados', 'votos', 'evaluaciones'], 'activo' => true,
        ]);
    }
}
