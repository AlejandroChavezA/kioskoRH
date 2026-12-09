<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Acceso de cada empleado al kiosco. Lo crea el kiosco (no viene de la plantilla).
        // Sin pin_hash = todavía no activa su acceso: la primera vez confirma con su NSS y crea su PIN.
        Schema::create('accesos_kiosco', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->unique()->constrained('empleados')->cascadeOnDelete();
            $table->string('pin_hash')->nullable();
            $table->unsignedTinyInteger('intentos_fallidos')->default(0);
            $table->timestamp('bloqueado_hasta')->nullable();
            $table->timestamp('pin_creado')->nullable();
            $table->timestamp('ultimo_acceso')->nullable();
            $table->timestamps();
        });

        // Registro de accesos y acciones sensibles. Solo se agregan renglones; nunca se editan.
        Schema::create('bitacora', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 20); // acceso, alerta, datos, accion, config, sensible, documento
            $table->string('accion', 120);
            $table->string('detalle')->nullable();
            $table->foreignId('empleado_id')->nullable()->constrained('empleados')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bitacora');
        Schema::dropIfExists('accesos_kiosco');
    }
};
