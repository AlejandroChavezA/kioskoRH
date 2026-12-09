<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('importaciones', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 30)->default('plantilla');
            $table->string('archivo');
            // cargando → revisada → publicada | descartada; o con_errores si el archivo no pasa la validación
            $table->string('estado', 20)->default('cargando');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('nuevos')->default(0);
            $table->unsignedInteger('cambios')->default(0);
            $table->unsignedInteger('sin_cambios')->default(0);
            $table->unsignedInteger('faltantes')->default(0);
            $table->boolean('requiere_confirmacion')->default(false);
            $table->json('errores')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('publicada_en')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('importaciones');
    }
};
