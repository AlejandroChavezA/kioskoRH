<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A quién va dirigida la carta (diciembre 2026). Vacío: la institución del trámite o "A quien corresponda". */
    public function up(): void
    {
        Schema::table('solicitudes_cartas', function (Blueprint $table) {
            $table->string('dirigida', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes_cartas', function (Blueprint $table) {
            $table->dropColumn('dirigida');
        });
    }
};
