<?php

namespace Tests\Feature;

use App\Services\Dwh\AnalyticsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DwhTeacherStabilityScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'dwh_configuracion',
            'dwh_eventos_estabilidad',
            'dwh_fact_intentos',
            'dwh_fact_respuestas',
            'dwh_dim_simulacro',
            'dwh_dim_alumno',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('dwh_dim_alumno', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('usuario_origen_id');
        });

        Schema::create('dwh_dim_simulacro', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('total_preguntas')->nullable();
            $table->decimal('puntaje_correcta', 7, 3)->nullable();
            $table->decimal('puntaje_incorrecta', 7, 3)->nullable();
            $table->decimal('puntaje_blanco', 7, 3)->nullable();
        });

        Schema::create('dwh_fact_intentos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('intento_origen_id');
            $table->unsignedBigInteger('alumno_id');
            $table->unsignedBigInteger('seccion_id')->nullable();
            $table->unsignedBigInteger('simulacro_id')->nullable();
            $table->string('tipo', 20);
            $table->decimal('puntaje', 10, 3)->nullable();
            $table->dateTime('fecha_fin')->nullable();
        });

        Schema::create('dwh_fact_respuestas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('intento_id');
            $table->string('resultado', 20)->nullable();
        });

        Schema::create('dwh_eventos_estabilidad', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('alumno_id');
            $table->unsignedBigInteger('intento_origen_id')->nullable();
            $table->dateTime('detectado_en');
        });

        Schema::create('dwh_configuracion', function (Blueprint $table) {
            $table->id();
            $table->string('clave')->unique();
            $table->string('valor');
        });

        DB::table('dwh_dim_alumno')->insert(['id' => 1, 'usuario_origen_id' => 101]);
        DB::table('dwh_dim_simulacro')->insert([
            'id' => 1,
            'total_preguntas' => 100,
            'puntaje_correcta' => 20,
            'puntaje_incorrecta' => -1.125,
            'puntaje_blanco' => 0,
        ]);
        DB::table('dwh_configuracion')->insert([
            ['clave' => 'estabilidad_cv_verde', 'valor' => '10'],
            ['clave' => 'estabilidad_cv_amarillo', 'valor' => '20'],
        ]);

        $intentos = [
            [1, 1, 100, '2026-01-01 10:00:00'],
            [1, 1, 100, '2026-01-02 10:00:00'],
            [1, 1, 100, '2026-01-03 10:00:00'],
            [1, 2, 10, '2026-01-04 10:00:00'],
            [1, 2, 100, '2026-01-05 10:00:00'],
            [1, 2, 10, '2026-01-06 10:00:00'],
        ];

        foreach ($intentos as $index => [$alumnoId, $seccionId, $puntaje, $fecha]) {
            DB::table('dwh_fact_intentos')->insert([
                'id' => $index + 1,
                'intento_origen_id' => $index + 1,
                'alumno_id' => $alumnoId,
                'seccion_id' => $seccionId,
                'simulacro_id' => 1,
                'tipo' => 'simulacro',
                'puntaje' => $puntaje,
                'fecha_fin' => $fecha,
            ]);

            for ($answer = 1; $answer <= 30; $answer++) {
                DB::table('dwh_fact_respuestas')->insert([
                    'intento_id' => $index + 1,
                    'resultado' => $answer <= 20 ? 'correcta' : 'incorrecta',
                ]);
            }
        }
    }

    public function test_el_semaforo_docente_solo_considera_intentos_de_su_seccion(): void
    {
        $analytics = app(AnalyticsService::class);

        $seccionUno = $analytics->estabilidad(101, 1);
        $seccionDos = $analytics->estabilidad(101, 2);

        $this->assertSame('verde', $seccionUno['semaforo']);
        $this->assertSame(3, $seccionUno['simulacros']);
        $this->assertSame('rojo', $seccionDos['semaforo']);
        $this->assertSame(3, $seccionDos['simulacros']);
    }

    public function test_los_intentos_con_menos_de_treinta_respuestas_no_cuentan_para_el_semaforo(): void
    {
        $ultimaRespuesta = DB::table('dwh_fact_respuestas')
            ->where('intento_id', 3)
            ->orderByDesc('id')
            ->value('id');

        DB::table('dwh_fact_respuestas')->where('id', $ultimaRespuesta)->delete();

        $resultado = app(AnalyticsService::class)->estabilidad(101, 1);

        $this->assertSame('gris', $resultado['semaforo']);
        $this->assertSame(2, $resultado['simulacros']);
        $this->assertSame(30, $resultado['respuestas_minimas']);
    }
}
