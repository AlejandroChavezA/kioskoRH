<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Columnas de datos que vienen del archivo (iguales en la tabla final y en la temporal). */
    private function datos(Blueprint $table): void
    {
        $table->string('planta', 30);
        $table->string('numero_nomina', 20);
        $table->string('nombre');
        $table->date('fecha_ingreso')->nullable();
        $table->string('turno', 60)->nullable();
        $table->string('categoria', 100)->nullable();
        $table->string('puesto', 150)->nullable();
        $table->string('clave_supervisor', 20)->nullable();
        $table->string('nombre_supervisor')->nullable();
        $table->string('centro_costos', 60)->nullable();
        $table->string('product_line', 100)->nullable();
        $table->string('seccion', 100)->nullable();
        $table->string('rfc', 13)->nullable();
        $table->date('fecha_nacimiento')->nullable();
        $table->string('genero', 20)->nullable();
        $table->string('telefono', 30)->nullable();
        $table->string('telefono_2', 30)->nullable();
        $table->string('nss', 15)->nullable();
        $table->string('calle', 150)->nullable();
        $table->string('numero_exterior', 20)->nullable();
        $table->string('colonia', 150)->nullable();
        $table->string('codigo_postal', 10)->nullable();
        // sha256 de todas las columnas de datos: si es igual, el renglón no cambió
        $table->char('huella', 64);
    }

    public function up(): void
    {
        // Copia de solo lectura de la plantilla. Solo la cambia una importación publicada.
        Schema::create('empleados', function (Blueprint $table) {
            $table->id();
            $this->datos($table);
            $table->foreignId('ultima_carga_id')->nullable()->constrained('importaciones')->nullOnDelete();
            // si el empleado no vino en una carga, se marca aquí en lugar de borrarlo; RH decide
            $table->foreignId('no_vino_en_carga_id')->nullable()->constrained('importaciones')->nullOnDelete();
            $table->timestamps();
            $table->unique(['planta', 'numero_nomina']);
            $table->index('clave_supervisor');
        });

        // Tabla temporal: el archivo se carga aquí, se valida y se compara antes de publicar
        Schema::create('empleados_staging', function (Blueprint $table) {
            $table->id();
            $table->foreignId('importacion_id')->constrained('importaciones')->cascadeOnDelete();
            $table->unsignedInteger('fila');
            $this->datos($table);
            $table->index(['importacion_id', 'planta', 'numero_nomina']);
        });

        // Historial: qué campo cambió, de qué valor a cuál y en qué carga
        Schema::create('empleado_cambios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->constrained('empleados')->cascadeOnDelete();
            $table->foreignId('importacion_id')->constrained('importaciones')->cascadeOnDelete();
            $table->string('campo', 40);
            $table->string('valor_anterior')->nullable();
            $table->string('valor_nuevo')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['empleado_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empleado_cambios');
        Schema::dropIfExists('empleados_staging');
        Schema::dropIfExists('empleados');
    }
};
