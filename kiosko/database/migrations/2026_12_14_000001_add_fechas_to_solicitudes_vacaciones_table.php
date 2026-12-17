<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Días elegidos uno por uno (cliente, diciembre 2026): ya no se elige primer y último día, se toca cada día.
     * Pueden no ser seguidos (un lunes y un jueves). fecha_inicio y fecha_fin quedan como el primero y el último.
     * Las solicitudes anteriores no la traen: sus días son los laborables entre fecha_inicio y fecha_fin.
     */
    public function up(): void
    {
        Schema::table('solicitudes_vacaciones', function (Blueprint $table) {
            $table->json('fechas')->nullable()->after('fecha_fin'); // ["2027-02-01", "2027-02-04"], en orden
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes_vacaciones', function (Blueprint $table) {
            $table->dropColumn('fechas');
        });
    }
};
