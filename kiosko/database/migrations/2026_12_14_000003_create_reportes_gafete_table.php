<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pérdida de gafete o tarjeta de acceso (cliente, diciembre 2026): el empleado lo reporta en "Te escuchamos",
     * RH hace la solicitud de pago para reponerlo y caseta lo ve para saber que esa persona viene sin gafete.
     */
    public function up(): void
    {
        Schema::create('reportes_gafete', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->nullable()->unique();
            $table->foreignId('empleado_id')->constrained('empleados');
            $table->string('que', 20);                       // gafete, acceso, ambos (ReporteGafete::QUE)
            $table->string('estado', 20)->default('pendiente');   // pendiente → pago_solicitado
            $table->foreignId('rh_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rh_resuelto_en')->nullable();
            $table->timestamps();
            $table->index(['estado', 'created_at']);
            $table->index(['empleado_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reportes_gafete');
    }
};
