<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Reportes de "Te escuchamos" (Pago, Transporte, Comedor, Checadas, Quejas) y las respuestas de RH. */
    public function up(): void
    {
        Schema::create('reportes', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->nullable()->unique();
            $table->foreignId('empleado_id')->constrained('empleados');
            $table->string('tema', 20);
            $table->string('motivo', 80);
            $table->string('cuando', 40)->nullable();
            $table->string('ruta', 80)->nullable();
            $table->string('comentario', 500)->nullable();
            $table->string('estado', 20)->default('nuevo');     // nuevo | proceso | cerrado
            $table->boolean('sin_leer')->default(false);        // RH respondió y el empleado aún no lo abre
            $table->timestamp('cerrado_en')->nullable();
            $table->foreignId('cerrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['empleado_id', 'estado']);
            $table->index(['estado', 'created_at']);
        });
        Schema::create('reporte_respuestas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporte_id')->constrained('reportes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('texto', 1000);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reporte_respuestas');
        Schema::dropIfExists('reportes');
    }
};
