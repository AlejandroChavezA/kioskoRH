<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Permisos especiales (cliente, diciembre 2026): matrimonio y fallecimiento. Los aprueba el jefe directo; el acta va a RH. */
    public function up(): void
    {
        Schema::create('permisos_especiales', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->nullable()->unique();
            $table->foreignId('empleado_id')->constrained('empleados');
            $table->string('tipo', 20);                     // matrimonio | fallecimiento
            $table->json('fechas');                         // los días de trabajo que cubre (Y-m-d)
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->string('familiar', 40)->nullable();     // solo fallecimiento
            $table->string('estado', 20)->default('con_jefe');
            $table->foreignId('jefe_empleado_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->timestamp('jefe_resuelto_en')->nullable();
            $table->string('jefe_motivo', 300)->nullable();
            $table->string('documento', 60);
            $table->date('limite');                         // para llevar el acta a RH
            $table->timestamp('documento_recibido_en')->nullable();
            $table->foreignId('rh_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['empleado_id', 'fecha_inicio']);
            $table->index(['jefe_empleado_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permisos_especiales');
    }
};
