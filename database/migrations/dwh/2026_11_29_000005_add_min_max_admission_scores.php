<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dwh_config_puntajes_ingreso', function (Blueprint $table) {
            $table->decimal('puntaje_minimo', 10, 3)->nullable()->after('puntaje_referencial');
            $table->decimal('puntaje_maximo', 10, 3)->nullable()->after('puntaje_minimo');
        });
    }

    public function down(): void
    {
        Schema::table('dwh_config_puntajes_ingreso', function (Blueprint $table) {
            $table->dropColumn(['puntaje_minimo', 'puntaje_maximo']);
        });
    }
};
