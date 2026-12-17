<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reposición del gafete (cliente, diciembre 2026): después de la solicitud de pago, RH (Laborales) marca que ya
     * se pagó; caseta avisa que está listo (a la persona le sale el aviso en el kiosco) y luego marca que lo entregó.
     */
    public function up(): void
    {
        Schema::table('reportes_gafete', function (Blueprint $table) {
            $table->timestamp('pagado_en')->nullable();
            $table->foreignId('pagado_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('listo_en')->nullable();
            $table->foreignId('listo_empleado_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->timestamp('entregado_en')->nullable();
            $table->foreignId('entregado_empleado_id')->nullable()->constrained('empleados')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reportes_gafete', function (Blueprint $table) {
            $table->dropConstrainedForeignId('entregado_empleado_id');
            $table->dropColumn('entregado_en');
            $table->dropConstrainedForeignId('listo_empleado_id');
            $table->dropColumn('listo_en');
            $table->dropConstrainedForeignId('pagado_user_id');
            $table->dropColumn('pagado_en');
        });
    }
};
