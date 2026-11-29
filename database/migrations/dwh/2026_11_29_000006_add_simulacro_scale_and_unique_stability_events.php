<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('dwh_dim_simulacro', function (Blueprint $table) {
            $table->decimal('puntaje_correcta', 7, 3)->nullable();
            $table->decimal('puntaje_incorrecta', 7, 3)->nullable();
            $table->decimal('puntaje_blanco', 7, 3)->nullable();
        });

        Schema::table('dwh_eventos_estabilidad', function (Blueprint $table) {
            $table->unique('intento_origen_id', 'dwh_evento_intento_uq');
        });
    }

    public function down(): void
    {
        Schema::table('dwh_eventos_estabilidad', function (Blueprint $table) {
            $table->dropUnique('dwh_evento_intento_uq');
        });

        Schema::table('dwh_dim_simulacro', function (Blueprint $table) {
            $table->dropColumn(['puntaje_correcta', 'puntaje_incorrecta', 'puntaje_blanco']);
        });
    }
};
