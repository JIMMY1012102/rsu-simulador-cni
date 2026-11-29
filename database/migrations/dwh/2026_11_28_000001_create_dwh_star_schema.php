<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dwh_dim_fecha', function (Blueprint $t) {
            $t->id(); $t->date('fecha')->unique(); $t->unsignedSmallInteger('dia');
            $t->unsignedTinyInteger('mes'); $t->string('mes_nombre', 15);
            $t->unsignedSmallInteger('trimestre'); $t->unsignedSmallInteger('anio');
            $t->unsignedTinyInteger('dia_semana'); $t->string('dia_nombre', 15);
            $t->boolean('fin_semana')->default(false);
        });
        Schema::create('dwh_dim_alumno', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('usuario_origen_id')->unique();
            $t->string('codigo_mascarado', 30)->unique();
            $t->unsignedBigInteger('seccion_origen_id')->nullable();
            $t->string('seccion_nombre', 80)->nullable();
            $t->boolean('activo')->default(true); $t->timestamps();
            $t->index('seccion_origen_id');
        });
        Schema::create('dwh_dim_carrera', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('carrera_origen_id');
            $t->string('carrera_nombre', 180); $t->unsignedBigInteger('area_postulacion_origen_id')->nullable();
            $t->string('area_postulacion_nombre', 180)->nullable();
            $t->date('vigente_desde'); $t->date('vigente_hasta')->nullable();
            $t->boolean('es_actual')->default(true); $t->timestamps();
            $t->unique(['carrera_origen_id', 'vigente_desde'], 'dwh_carrera_version_uq');
            $t->index(['carrera_origen_id', 'es_actual']);
        });
        Schema::create('dwh_dim_seccion', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('seccion_origen_id')->unique();
            $t->string('seccion_nombre', 80); $t->string('grado', 30)->nullable();
        });
        Schema::create('dwh_dim_tema', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('tema_origen_id')->unique();
            $t->string('tema_nombre', 180); $t->unsignedBigInteger('area_origen_id')->nullable();
            $t->string('area_nombre', 180)->nullable(); $t->string('bloque', 80)->nullable();
            $t->index('area_origen_id');
        });
        Schema::create('dwh_dim_pregunta', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('pregunta_origen_id')->unique();
            $t->unsignedBigInteger('tema_origen_id')->nullable();
            $t->string('nivel', 30)->nullable(); $t->boolean('activa')->default(true);
            $t->index('tema_origen_id');
        });
        Schema::create('dwh_dim_simulacro', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('simulacro_origen_id')->unique();
            $t->string('simulacro_nombre', 180); $t->unsignedSmallInteger('total_preguntas')->nullable();
        });
        Schema::create('dwh_fact_intentos', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('intento_origen_id')->unique();
            $t->unsignedBigInteger('fecha_id'); $t->unsignedBigInteger('alumno_id');
            $t->unsignedBigInteger('carrera_id')->nullable(); $t->unsignedBigInteger('seccion_id')->nullable();
            $t->unsignedBigInteger('simulacro_id')->nullable();
            $t->unsignedSmallInteger('total_preguntas'); $t->unsignedSmallInteger('correctas')->default(0);
            $t->unsignedSmallInteger('incorrectas')->default(0); $t->unsignedSmallInteger('en_blanco')->default(0);
            $t->decimal('puntaje', 10, 3)->nullable(); $t->decimal('duracion_segundos', 12, 2)->nullable();
            $t->string('tipo', 20); $t->dateTime('fecha_inicio'); $t->dateTime('fecha_fin')->nullable();
            $t->unsignedBigInteger('etl_run_id')->nullable(); $t->timestamps();
            $t->index(['fecha_id', 'carrera_id', 'seccion_id'], 'dwh_fact_intentos_slice_idx');
            $t->index('alumno_id'); $t->index('simulacro_id');
        });
        Schema::create('dwh_fact_respuestas', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('respuesta_origen_id')->unique();
            $t->unsignedBigInteger('fecha_id'); $t->unsignedBigInteger('alumno_id');
            $t->unsignedBigInteger('carrera_id')->nullable(); $t->unsignedBigInteger('seccion_id')->nullable();
            $t->unsignedBigInteger('tema_id'); $t->unsignedBigInteger('pregunta_id');
            $t->unsignedBigInteger('intento_id'); $t->string('resultado', 20)->nullable();
            $t->decimal('puntaje_obtenido', 9, 3)->nullable(); $t->decimal('tiempo_segundos', 12, 2)->nullable();
            $t->unsignedBigInteger('etl_run_id')->nullable(); $t->timestamps();
            $t->index(['tema_id', 'seccion_id', 'fecha_id'], 'dwh_fact_respuestas_olap_idx');
            $t->index(['pregunta_id', 'resultado']);
        });
        Schema::create('dwh_etl_runs', function (Blueprint $t) {
            $t->id(); $t->string('proceso', 80); $t->string('estado', 20);
            $t->dateTime('iniciado_en'); $t->dateTime('finalizado_en')->nullable();
            $t->unsignedInteger('registros_leidos')->default(0); $t->unsignedInteger('registros_cargados')->default(0);
            $t->unsignedInteger('duplicados')->default(0); $t->unsignedInteger('rechazados')->default(0);
            $t->text('resumen')->nullable(); $t->timestamps(); $t->index(['proceso', 'iniciado_en']);
        });
        Schema::create('dwh_etl_errors', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('etl_run_id'); $t->string('tabla_origen', 100);
            $t->unsignedBigInteger('registro_origen_id')->nullable(); $t->string('regla', 120);
            $t->text('detalle'); $t->dateTime('creado_en'); $t->index('etl_run_id');
        });
        Schema::create('dwh_auditoria', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('usuario_id')->nullable(); $t->string('rol', 30)->nullable();
            $t->string('accion', 100); $t->string('recurso', 160); $t->string('ip_hash', 64)->nullable();
            $t->dateTime('consultado_en'); $t->index(['recurso', 'consultado_en']);
        });
    }

    public function down(): void
    {
        foreach (['dwh_auditoria','dwh_etl_errors','dwh_etl_runs','dwh_fact_respuestas','dwh_fact_intentos','dwh_dim_simulacro','dwh_dim_pregunta','dwh_dim_tema','dwh_dim_seccion','dwh_dim_carrera','dwh_dim_alumno','dwh_dim_fecha'] as $table) Schema::dropIfExists($table);
    }
};