<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Perfil caseta (cliente, diciembre 2026): empleados que el super admin elige en el panel. Entran al kiosco como
     * cualquiera y además ven, solo para consultar, los gafetes perdidos (y después los permisos por horas).
     */
    public function up(): void
    {
        Schema::create('personal_caseta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->unique()->constrained('empleados');
            $table->foreignId('asignado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_caseta');
    }
};
