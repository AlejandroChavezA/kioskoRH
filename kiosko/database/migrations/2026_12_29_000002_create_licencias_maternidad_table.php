<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Licencia de maternidad (diciembre 2026): avisa la empleada, nadie la aprueba y RH la registra con la incapacidad del IMSS. */
    public function up(): void
    {
        Schema::create('licencias_maternidad', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->nullable()->unique();
            $table->foreignId('empleado_id')->constrained('empleados');
            $table->date('fecha_parto');              // probable
            $table->date('inicio');                   // estimado; al registrar, el de la incapacidad
            $table->date('fin');
            $table->string('estado', 20)->default('en_rh');
            $table->timestamp('registrada_en')->nullable();
            $table->foreignId('rh_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['empleado_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('licencias_maternidad');
    }
};
