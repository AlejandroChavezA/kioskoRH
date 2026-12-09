<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Votación del mes en el kiosco: compañero destacado y supervisor destacado.
        // Un voto por categoría por mes. Se guarda quién votó solo para impedir que vote dos veces;
        // el panel muestra conteos, no quién votó por quién.
        Schema::create('votos', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->nullable()->unique();
            $table->string('periodo', 7);            // 2026-12
            $table->string('categoria', 20);         // companero, supervisor (App\Models\Voto::CATEGORIAS)
            $table->foreignId('empleado_id')->constrained('empleados');
            $table->foreignId('nominado_id')->constrained('empleados');
            $table->timestamps();
            $table->unique(['empleado_id', 'categoria', 'periodo']);
            $table->index(['periodo', 'categoria', 'nominado_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('votos');
    }
};
