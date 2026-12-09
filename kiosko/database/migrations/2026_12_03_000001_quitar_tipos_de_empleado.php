<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ya no hay tipos de empleado (operador, salary, coordinador, gerente).
     * La única diferencia es si la persona tiene gente a cargo, y eso sale de Clave Supervisor.
     */
    public function up(): void
    {
        Schema::dropIfExists('perfiles_asignados');
        Schema::dropIfExists('categorias_tipo');
    }

    public function down(): void
    {
        Schema::create('categorias_tipo', function (Blueprint $table) {
            $table->id();
            $table->string('categoria')->unique();
            $table->string('tipo', 20);
            $table->timestamps();
        });
        Schema::create('perfiles_asignados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->unique()->constrained('empleados')->cascadeOnDelete();
            $table->string('perfil', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }
};
