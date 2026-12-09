<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Evaluación de desempeño anual. La llena el jefe directo en el kiosco; el empleado la confirma
        // y RH la imprime para firmar. Solo se guardan las respuestas: el formato se arma al imprimir.
        Schema::create('evaluaciones_desempeno', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->nullable()->unique();
            $table->unsignedSmallInteger('anio');
            $table->foreignId('empleado_id')->constrained('empleados');
            $table->foreignId('evaluador_id')->constrained('empleados');
            $table->string('estado', 20)->default('borrador');   // borrador, enviada, confirmada, impresa
            $table->json('metas')->nullable();                   // [{nombre, calif, comentario}]
            $table->json('conductas')->nullable();               // {A: {calif, comentario}, … F}
            $table->text('desarrollo')->nullable();
            $table->text('comentario_final')->nullable();
            $table->decimal('promedio_metas', 4, 2)->nullable();
            $table->decimal('promedio_conductas', 4, 2)->nullable();
            $table->decimal('promedio_final', 4, 2)->nullable();
            $table->timestamp('enviada_en')->nullable();
            $table->timestamp('confirmada_en')->nullable();
            $table->timestamp('impresa_en')->nullable();
            $table->foreignId('impresa_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['empleado_id', 'anio']);
            $table->index(['evaluador_id', 'anio']);
            $table->index(['anio', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluaciones_desempeno');
    }
};
