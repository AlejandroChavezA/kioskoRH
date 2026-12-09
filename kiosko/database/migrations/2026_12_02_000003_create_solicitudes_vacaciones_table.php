<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Solicitudes de vacaciones hechas en el kiosco. Las crea el kiosco (no vienen del Excel).
     * Recorrido: con_jefe → (jefe directo autoriza) → con_rh → (RH) → aprobada.
     * Si no se encuentra al jefe directo, entra directo como con_rh.
     */
    public function up(): void
    {
        Schema::create('solicitudes_vacaciones', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->nullable()->unique();
            $table->foreignId('empleado_id')->constrained('empleados')->cascadeOnDelete();
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->unsignedSmallInteger('dias');
            $table->date('regreso')->nullable();
            $table->string('estado', 20)->index(); // con_jefe | rechazada_jefe | con_rh | aprobada | rechazada_rh | cancelada

            // jefe directo al momento de pedirla (sale de Clave Supervisor)
            $table->foreignId('jefe_empleado_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->timestamp('jefe_resuelto_en')->nullable();
            $table->string('jefe_motivo', 300)->nullable();

            $table->foreignId('rh_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rh_resuelto_en')->nullable();
            $table->string('rh_motivo', 500)->nullable();

            $table->timestamps();
            $table->index(['jefe_empleado_id', 'estado']);
            $table->index(['empleado_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_vacaciones');
    }
};
