<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Columnas que vienen del archivo de saldos (iguales en la tabla final y en la temporal). */
    private function datos(Blueprint $table): void
    {
        $table->string('planta', 30);
        $table->string('numero_nomina', 20);
        $table->string('nombre')->nullable();          // solo para revisar contra la plantilla
        $table->string('tabla_prestaciones', 100)->nullable();
        $table->string('numero_departamento', 30)->nullable();
        $table->string('nombre_departamento', 150)->nullable();
        $table->decimal('saldo', 8, 2);                 // "Saldo Total sumando Proporcion"
        $table->char('huella', 64);
    }

    public function up(): void
    {
        // Saldo de vacaciones según nómina. Copia de solo lectura: cada carga publicada reemplaza
        // los saldos de las plantas que trae. Se liga al empleado por planta + número de nómina
        // (sin llave foránea) para que no importe qué archivo se sube primero.
        Schema::create('saldos_vacaciones', function (Blueprint $table) {
            $table->id();
            $this->datos($table);
            $table->foreignId('importacion_id')->nullable()->constrained('importaciones')->nullOnDelete();
            $table->timestamps();
            $table->unique(['planta', 'numero_nomina']);
        });

        Schema::create('saldos_vacaciones_staging', function (Blueprint $table) {
            $table->id();
            $table->foreignId('importacion_id')->constrained('importaciones')->cascadeOnDelete();
            $table->unsignedInteger('fila');
            $this->datos($table);
            $table->index(['importacion_id', 'planta', 'numero_nomina']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saldos_vacaciones_staging');
        Schema::dropIfExists('saldos_vacaciones');
    }
};
