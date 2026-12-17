<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Días sin goce de sueldo (cliente, diciembre 2026). Si no le alcanzan los días, primero se usan sus días
     * de vacaciones (enteros) y el resto va sin goce: pide 3 y tiene 2 → 2 de vacaciones y 1 sin goce.
     * Con 0 días disponibles toda la solicitud es un permiso sin goce. Las dos partes las aprueba el jefe directo.
     */
    public function up(): void
    {
        Schema::table('solicitudes_vacaciones', function (Blueprint $table) {
            $table->unsignedSmallInteger('dias_sin_goce')->default(0)->after('dias');
            $table->date('vacaciones_hasta')->nullable()->after('dias_sin_goce'); // último día de vacaciones pagadas
            $table->date('sin_goce_desde')->nullable()->after('vacaciones_hasta'); // primer día sin goce de sueldo
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes_vacaciones', function (Blueprint $table) {
            $table->dropColumn(['dias_sin_goce', 'vacaciones_hasta', 'sin_goce_desde']);
        });
    }
};
