<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Usuarios del panel de administración: super admin (TI) y Admin RH. Entran con usuario y contraseña.
        Schema::table('users', function (Blueprint $table) {
            $table->string('usuario', 60)->nullable()->unique()->after('name');
            $table->string('email')->nullable()->change();
            $table->string('rol', 20)->default('admin_rh')->after('password'); // super_admin | admin_rh
            $table->json('secciones')->nullable()->after('rol');              // secciones que ve un Admin RH
            $table->boolean('activo')->default(true)->after('secciones');
            $table->timestamp('ultimo_acceso')->nullable()->after('activo');
        });

        // Qué valor de "Categoria" de la plantilla es operador y cuál es salary. Lo define el super admin.
        Schema::create('categorias_tipo', function (Blueprint $table) {
            $table->id();
            $table->string('categoria', 100)->unique();
            $table->string('tipo', 20); // operador | salary
            $table->timestamps();
        });

        // Tipo asignado a mano (gerente, coordinador...). Tiene prioridad sobre el que sale de la categoría.
        Schema::create('perfiles_asignados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->unique()->constrained('empleados')->cascadeOnDelete();
            $table->string('perfil', 20); // operador | salary | coordinador | gerente
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perfiles_asignados');
        Schema::dropIfExists('categorias_tipo');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['usuario']);
            $table->dropColumn(['usuario', 'rol', 'secciones', 'activo', 'ultimo_acceso']);
        });
    }
};
