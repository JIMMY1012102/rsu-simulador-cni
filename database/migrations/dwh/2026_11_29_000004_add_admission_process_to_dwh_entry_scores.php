<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dwh_config_puntajes_ingreso', function (Blueprint $table) {
            $table->string('proceso_admision', 20)->nullable()->after('carrera_nombre');
            $table->string('tipo_referencia', 30)->default('ultimo_ingresante')->after('puntaje_referencial');
            $table->index(
                ['carrera_origen_id', 'proceso_admision', 'tipo_referencia'],
                'dwh_puntaje_carrera_proceso_tipo_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('dwh_config_puntajes_ingreso', function (Blueprint $table) {
            $table->dropIndex('dwh_puntaje_carrera_proceso_tipo_idx');
            $table->dropColumn(['proceso_admision', 'tipo_referencia']);
        });
    }
};
