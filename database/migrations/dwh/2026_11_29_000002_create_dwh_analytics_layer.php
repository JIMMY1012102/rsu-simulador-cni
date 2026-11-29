<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('dwh_stg_intentos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('etl_run_id')->index();
            $t->unsignedBigInteger('intento_origen_id');
            $t->json('payload');
            $t->boolean('procesado')->default(false);
            $t->dateTime('staged_at');
            $t->unique(['etl_run_id', 'intento_origen_id'], 'dwh_stg_intento_run_uq');
        });
        Schema::create('dwh_alertas_similitud', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('intento_a')->index();
            $t->unsignedBigInteger('intento_b')->index();
            $t->unsignedInteger('preguntas_compartidas');
            $t->decimal('coincidencia_respuestas', 6, 4)->nullable();
            $t->string('estado', 30)->default('para_revision');
            $t->boolean('es_simulado')->default(false);
            $t->dateTime('detectado_en');
            $t->unique(['intento_a', 'intento_b'], 'dwh_similitud_pair_uq');
        });
        Schema::create('dwh_benchmark_consultas', function (Blueprint $t) {
            $t->id();
            $t->string('consulta', 120);
            $t->string('origen', 20);
            $t->decimal('duracion_ms', 12, 3);
            $t->unsignedInteger('filas_resultado')->default(0);
            $t->string('version', 80)->nullable();
            $t->dateTime('medido_en');
        });
        Schema::create('dwh_planes_estudio', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('alumno_id')->index();
            $t->unsignedBigInteger('usuario_origen_id')->index();
            $t->unsignedSmallInteger('horas_disponibles');
            $t->string('algoritmo', 30)->default('PSO');
            $t->boolean('es_simulado')->default(false);
            $t->string('estado', 20)->default('generado');
            $t->json('parametros')->nullable();
            $t->dateTime('generado_en');
            $t->timestamps();
        });
        Schema::create('dwh_plan_detalles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('plan_id')->index();
            $t->unsignedBigInteger('tema_id')->index();
            $t->decimal('horas_asignadas', 7, 2);
            $t->decimal('prioridad', 8, 4)->default(0);
            $t->decimal('tasa_falla_base', 6, 4)->nullable();
            $t->timestamps();
        });
        Schema::create('dwh_eventos_estabilidad', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('alumno_id')->index();
            $t->unsignedBigInteger('intento_origen_id')->nullable()->index();
            $t->decimal('puntaje_anterior', 10, 3)->nullable();
            $t->decimal('puntaje_actual', 10, 3)->nullable();
            $t->decimal('variacion_porcentual', 8, 3)->nullable();
            $t->string('semaforo', 12);
            $t->dateTime('detectado_en');
            $t->boolean('es_simulado')->default(false);
            $t->timestamps();
        });
        Schema::create('dwh_config_puntajes_ingreso', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('carrera_origen_id')->index();
            $t->string('carrera_nombre', 180);
            $t->decimal('puntaje_referencial', 10, 3);
            $t->string('fuente', 255);
            $t->date('vigente_desde')->nullable();
            $t->date('vigente_hasta')->nullable();
            $t->boolean('es_simulado')->default(false);
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });
        Schema::create('dwh_calidad_preguntas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('pregunta_id')->unique();
            $t->unsignedInteger('respuestas_validas')->default(0);
            $t->decimal('indice_dificultad', 7, 4)->nullable();
            $t->decimal('indice_discriminacion', 7, 4)->nullable();
            $t->string('interpretacion', 40)->nullable();
            $t->dateTime('calculado_en');
            $t->timestamps();
        });
        Schema::create('dwh_reportes_calidad', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('etl_run_id')->nullable()->index();
            $t->string('regla', 120);
            $t->string('tabla_dwh', 100);
            $t->unsignedInteger('registros_afectados')->default(0);
            $t->text('detalle')->nullable();
            $t->dateTime('generado_en');
        });
        Schema::create('dwh_linaje', function (Blueprint $t) {
            $t->id();
            $t->string('tabla_destino', 100);
            $t->string('columna_destino', 100);
            $t->string('tabla_origen', 100);
            $t->string('columna_origen', 100);
            $t->string('regla_transformacion', 500)->nullable();
            $t->unsignedBigInteger('etl_run_id')->nullable();
            $t->timestamps();
            $t->index(['tabla_destino', 'columna_destino']);
        });
        Schema::create('dwh_resumen_diario', function (Blueprint $t) {
            $t->id();
            $t->date('fecha');
            $t->unsignedBigInteger('seccion_id')->nullable();
            $t->unsignedBigInteger('tema_id')->nullable();
            $t->unsignedInteger('respuestas')->default(0);
            $t->unsignedInteger('fallas')->default(0);
            $t->decimal('puntaje_promedio', 10, 3)->nullable();
            $t->timestamps();
            $t->unique(['fecha', 'seccion_id', 'tema_id'], 'dwh_resumen_diario_uq');
        });
    }

    public function down(): void
    {
        foreach (['dwh_benchmark_consultas','dwh_alertas_similitud','dwh_stg_intentos','dwh_resumen_diario','dwh_linaje','dwh_reportes_calidad','dwh_calidad_preguntas','dwh_config_puntajes_ingreso','dwh_eventos_estabilidad','dwh_plan_detalles','dwh_planes_estudio'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};