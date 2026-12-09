<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cartas que el empleado pide en el kiosco. RH las imprime por tandas en su oficina.
        // Solo se guarda la petición: la carta se arma al momento de imprimir, no se guarda.
        Schema::create('solicitudes_cartas', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->nullable()->unique();
            $table->foreignId('empleado_id')->constrained('empleados');
            $table->string('tramite', 30);      // fonacot, visa… (App\Support\Cartas::TRAMITES)
            $table->string('constancia', 20);   // laboral, guarderia, salario
            $table->string('estado', 20)->default('por_imprimir');
            $table->timestamp('impresa_en')->nullable();
            $table->foreignId('impresa_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['estado', 'created_at']);
            $table->index(['empleado_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_cartas');
    }
};
