<?php

namespace Tests\Feature;

use App\Services\Dwh\AnalyticsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DwhPlanImprovementMetricTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('dwh_planes_estudio');
        Schema::dropIfExists('dwh_fact_intentos');
        Schema::dropIfExists('dwh_dim_simulacro');

        Schema::create('dwh_dim_simulacro', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('total_preguntas')->nullable();
            $table->decimal('puntaje_correcta', 7, 3)->nullable();
            $table->decimal('puntaje_incorrecta', 7, 3)->nullable();
            $table->decimal('puntaje_blanco', 7, 3)->nullable();
        });

        Schema::create('dwh_fact_intentos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('alumno_id');
            $table->string('tipo', 20);
            $table->dateTime('fecha_fin')->nullable();
            $table->decimal('puntaje', 10, 3)->nullable();
            $table->unsignedBigInteger('simulacro_id')->nullable();
        });

        Schema::create('dwh_planes_estudio', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('alumno_id');
            $table->dateTime('generado_en');
        });

        DB::table('dwh_dim_simulacro')->insert([
            ['id' => 1, 'total_preguntas' => 100, 'puntaje_correcta' => 20, 'puntaje_incorrecta' => -1.125, 'puntaje_blanco' => 0],
            ['id' => 2, 'total_preguntas' => 50, 'puntaje_correcta' => 2, 'puntaje_incorrecta' => -0.5, 'puntaje_blanco' => 0],
            ['id' => 3, 'total_preguntas' => null, 'puntaje_correcta' => null, 'puntaje_incorrecta' => null, 'puntaje_blanco' => null],
        ]);
    }

    public function test_compara_ultimo_intento_previo_con_primer_intento_posterior_de_la_misma_escala(): void
    {
        DB::table('dwh_planes_estudio')->insert([
            ['id' => 1, 'alumno_id' => 1, 'generado_en' => '2026-01-02 12:00:00'],
            ['id' => 2, 'alumno_id' => 1, 'generado_en' => '2026-01-03 12:00:00'],
            ['id' => 3, 'alumno_id' => 2, 'generado_en' => '2026-01-02 12:00:00'],
            ['id' => 4, 'alumno_id' => 3, 'generado_en' => '2026-01-02 12:00:00'],
            ['id' => 5, 'alumno_id' => 4, 'generado_en' => '2026-01-02 12:00:00'],
        ]);

        DB::table('dwh_fact_intentos')->insert([
            // Alumno 1: el plan antiguo también tendría una mejora; solo debe contarse el plan más reciente.
            ['alumno_id' => 1, 'tipo' => 'simulacro', 'fecha_fin' => '2026-01-01 10:00:00', 'puntaje' => 40, 'simulacro_id' => 1],
            // El plan más reciente usa 60 como base y su primer intento comparable sube a 65.
            ['alumno_id' => 1, 'tipo' => 'simulacro', 'fecha_fin' => '2026-01-03 10:00:00', 'puntaje' => 60, 'simulacro_id' => 1],
            ['alumno_id' => 1, 'tipo' => 'simulacro', 'fecha_fin' => '2026-01-04 10:00:00', 'puntaje' => 65, 'simulacro_id' => 1],
            ['alumno_id' => 1, 'tipo' => 'simulacro', 'fecha_fin' => '2026-01-05 10:00:00', 'puntaje' => 90, 'simulacro_id' => 1],

            // Alumno 2: el primer intento posterior baja; una mejora posterior no debe contarse.
            ['alumno_id' => 2, 'tipo' => 'simulacro', 'fecha_fin' => '2026-01-02 10:00:00', 'puntaje' => 70, 'simulacro_id' => 1],
            ['alumno_id' => 2, 'tipo' => 'simulacro', 'fecha_fin' => '2026-01-03 10:00:00', 'puntaje' => 65, 'simulacro_id' => 1],
            ['alumno_id' => 2, 'tipo' => 'simulacro', 'fecha_fin' => '2026-01-04 10:00:00', 'puntaje' => 95, 'simulacro_id' => 1],

            // Alumno 3: la escala posterior es distinta y no se puede comparar.
            ['alumno_id' => 3, 'tipo' => 'simulacro', 'fecha_fin' => '2026-01-02 10:00:00', 'puntaje' => 40, 'simulacro_id' => 1],
            ['alumno_id' => 3, 'tipo' => 'simulacro', 'fecha_fin' => '2026-01-03 10:00:00', 'puntaje' => 80, 'simulacro_id' => 2],

            // Alumno 4: escalas sin parámetros no prueban comparabilidad.
            ['alumno_id' => 4, 'tipo' => 'simulacro', 'fecha_fin' => '2026-01-02 10:00:00', 'puntaje' => 40, 'simulacro_id' => 3],
            ['alumno_id' => 4, 'tipo' => 'simulacro', 'fecha_fin' => '2026-01-03 10:00:00', 'puntaje' => 80, 'simulacro_id' => 3],
        ]);

        $this->assertSame(1, app(AnalyticsService::class)->alumnosConMejoraObservada());
    }
}
