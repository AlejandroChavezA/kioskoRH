<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cambios de datos personales pedidos en el kiosco (cliente, diciembre 2026): domicilio, teléfono y número de hijos.
     * Nada cambia hasta que RH lo valida. Hijos lleva acta de nacimiento y domicilio comprobante; si no lo lleva
     * a RH antes de `limite` (3 días hábiles de su turno), el kiosco le recuerda que no ha llevado los documentos.
     * El kiosco no es la fuente de los datos: RH lo actualiza en su sistema y llega con el siguiente Excel.
     */
    public function up(): void
    {
        Schema::create('solicitudes_datos', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->nullable()->unique();
            $table->foreignId('empleado_id')->constrained('empleados');
            $table->string('dato', 20);                     // domicilio, telefono, hijos (SolicitudDato::DATOS)
            $table->text('valor_anterior')->nullable();     // lo que había en la plantilla al pedirlo
            $table->text('valor_nuevo');
            $table->string('documento', 60)->nullable();    // qué tiene que llevar a RH; null: no lleva
            $table->date('limite')->nullable();             // hasta cuándo puede llevar el documento
            $table->string('estado', 20)->default('pendiente');
            $table->foreignId('rh_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rh_resuelto_en')->nullable();
            $table->string('rh_motivo', 500)->nullable();
            $table->timestamps();
            $table->index(['estado', 'created_at']);
            $table->index(['empleado_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_datos');
    }
};
