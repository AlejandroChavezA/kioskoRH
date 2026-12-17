<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permisos por horas (cliente, diciembre 2026): llegar tarde o salir temprano. Los pide el empleado en el kiosco
     * y los aprueba su jefe directo; caseta ve los aprobados del día.
     */
    public function up(): void
    {
        Schema::create('permisos_horas', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->nullable()->unique();
            $table->foreignId('empleado_id')->constrained('empleados');
            $table->string('tipo', 20);                 // llegar_tarde | salir_temprano
            $table->date('fecha');                      // el día de trabajo, como lo vive la persona
            $table->unsignedSmallInteger('minutos');    // cuánto tarde o cuánto antes
            $table->string('hora', 5)->nullable();      // a qué hora llega o sale (sin horario conocido: null)
            $table->dateTime('momento')->nullable();    // fecha y hora reales (los turnos de noche cruzan la medianoche)
            $table->string('horario', 80)->nullable();  // su horario cuando lo pidió
            $table->string('motivo', 60);
            $table->string('estado', 20)->default('con_jefe');
            $table->foreignId('jefe_empleado_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->timestamp('jefe_resuelto_en')->nullable();
            $table->string('jefe_motivo', 300)->nullable();
            $table->timestamps();
            $table->index(['empleado_id', 'fecha']);
            $table->index(['jefe_empleado_id', 'estado']);
            $table->index(['estado', 'momento']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permisos_horas');
    }
};
