<?php

namespace Tests\Feature;

use App\Services\Dwh\AnalyticsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DwhQuestionQualityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'dwh_calidad_preguntas',
            'dwh_fact_respuestas',
            'dwh_fact_intentos',
            'dwh_dim_simulacro',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('dwh_dim_simulacro', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('total_preguntas');
            $table->decimal('puntaje_correcta', 7, 3);
            $table->decimal('puntaje_incorrecta', 7, 3);
            $table->decimal('puntaje_blanco', 7, 3);
        });

        Schema::create('dwh_fact_intentos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('simulacro_id');
            $table->decimal('puntaje', 10, 3)->nullable();
        });

        Schema::create('dwh_fact_respuestas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pregunta_id');
            $table->unsignedBigInteger('intento_id');
            $table->string('resultado', 20);
            $table->decimal('puntaje_obtenido', 9, 3)->nullable();
        });

        Schema::create('dwh_calidad_preguntas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pregunta_id')->unique();
            $table->unsignedInteger('respuestas_validas')->default(0);
            $table->decimal('indice_dificultad', 7, 4)->nullable();
            $table->decimal('indice_discriminacion', 7, 4)->nullable();
            $table->string('interpretacion', 40)->nullable();
            $table->dateTime('calculado_en');
            $table->timestamps();
        });

        DB::table('dwh_dim_simulacro')->insert([
            'id' => 1,
            'total_preguntas' => 100,
            'puntaje_correcta' => 20,
            'puntaje_incorrecta' => -1.125,
            'puntaje_blanco' => 0,
        ]);

        $cases = [
            [90, 'correcta', 20],
            [80, 'correcta', 20],
            [20, 'incorrecta', -1.125],
            [10, 'incorrecta', -1.125],
        ];

        foreach ($cases as $index => [$puntaje, $resultado, $aporte]) {
            $intentoId = $index + 1;
            DB::table('dwh_fact_intentos')->insert([
                'id' => $intentoId,
                'simulacro_id' => 1,
                'puntaje' => $puntaje,
            ]);
            DB::table('dwh_fact_respuestas')->insert([
                'pregunta_id' => 501,
                'intento_id' => $intentoId,
                'resultado' => $resultado,
                'puntaje_obtenido' => $aporte,
            ]);
        }
    }

    public function test_calcula_dificultad_y_discriminacion_con_puntaje_corregido(): void
    {
        $evaluadas = app(AnalyticsService::class)->calidadPreguntas(4);

        $this->assertSame(1, $evaluadas);

        $pregunta = DB::table('dwh_calidad_preguntas')->where('pregunta_id', 501)->first();

        $this->assertSame(4, (int) $pregunta->respuestas_validas);
        $this->assertEqualsWithDelta(0.5, (float) $pregunta->indice_dificultad, 0.0001);
        $this->assertNotNull($pregunta->indice_discriminacion);
        $this->assertGreaterThan(0, (float) $pregunta->indice_discriminacion);
    }
}
