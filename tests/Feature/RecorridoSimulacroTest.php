<?php

namespace Tests\Feature;

use App\Livewire\Examen;
use App\Models\Seccion;
use App\Models\Usuario;
use App\Services\IntentoService;
use App\Services\ResultadoService;
use App\Services\SimulacroService;
use App\Support\PerfilExamenCni;
use Database\Seeders\AreaPostulacionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RecorridoSimulacroTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $docente;

    private Usuario $estudiante;

    private Usuario $otro;

    private int $area;

    private int $areaPostulacion;

    private int $tema;

    private array $preguntas = [];

    private int $simulacro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-20 10:00:00'));
        $this->seed(AreaPostulacionSeeder::class);
        $seccion = Seccion::create(['nombre' => 'A', 'grado' => '5to', 'activo' => true]);
        foreach (['docente', 'estudiante', 'otro'] as $nombre) {
            $this->$nombre = Usuario::create([
                'nombres' => $nombre, 'apellidos' => 'Integración', 'usuario' => $nombre,
                'password' => 'PruebaIntegracion123!', 'rol' => $nombre === 'docente' ? 'docente' : 'estudiante',
                'activo' => true, 'seccion_id' => $seccion->id,
            ]);
        }
        $this->areaPostulacion = (int) DB::table('areas_postulacion')->where('codigo', 'C')->value('id');
        $this->estudiante->update(['area_postulacion_id' => $this->areaPostulacion]);
        $this->otro->update(['area_postulacion_id' => $this->areaPostulacion]);
        DB::table('areas')->updateOrInsert(['nombre' => 'Álgebra'], ['bloque' => 'conocimientos', 'activo' => true]);
        $this->area = (int) DB::table('areas')->where('nombre', 'Álgebra')->value('id');
        DB::table('temas')->updateOrInsert(['area_id' => $this->area, 'nombre' => 'Ecuaciones'], ['activo' => true]);
        $this->tema = (int) DB::table('temas')->where('area_id', $this->area)->where('nombre', 'Ecuaciones')->value('id');
        for ($i = 1; $i <= 3; $i++) {
            $this->preguntas[] = $this->crearPregunta($this->tema, "Pregunta de integración {$i}");
        }
        $simulacro = DB::table('simulacros')->insertGetId([
            'nombre' => 'Simulacro de integración', 'tiempo_limite' => 30, 'total_preguntas' => 3,
            'cantidad_alternativas' => 4, 'puntaje_correcta' => 20, 'puntaje_incorrecta' => -1.125,
            'puntaje_blanco' => 0, 'fecha_inicio' => now()->subHour(), 'fecha_fin' => now()->addHour(),
            'activo' => true, 'creado_por' => $this->docente->id,
        ]);
        $this->simulacro = $simulacro;
        DB::table('simulacro_area')->insert([
            'simulacro_id' => $this->simulacro, 'area_id' => $this->area,
            'nivel' => 'mixto', 'cantidad_preguntas' => 3,
        ]);
        DB::table('area_postulacion_simulacro')->insert([
            'simulacro_id' => $this->simulacro, 'area_postulacion_id' => $this->areaPostulacion,
        ]);
    }

    private function crearPregunta(int $temaId, string $enunciado, string $nivel = 'basico'): int
    {
        $preguntaId = DB::table('preguntas')->insertGetId([
            'tema_id' => $temaId, 'enunciado' => $enunciado, 'nivel' => $nivel,
            'solucion' => 'Explicación reservada para después del examen.', 'activo' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['A', 'B', 'C', 'D'] as $letra) {
            DB::table('alternativas')->insert([
                'pregunta_id' => $preguntaId, 'letra' => $letra, 'texto' => "Opción {$letra}",
                'es_correcta' => $letra === 'A', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $preguntaId;
    }

    private function agregarBancoIndependiente(): void
    {
        foreach (PerfilExamenCni::DISTRIBUCION['C'] as $prefijo => $cantidad) {
            [$nombre, $bloque] = PerfilExamenCni::CURSOS[$prefijo];
            DB::table('areas')->updateOrInsert(['nombre' => $nombre], ['bloque' => $bloque, 'activo' => true]);
            $area = (int) DB::table('areas')->where('nombre', $nombre)->value('id');
            DB::table('temas')->updateOrInsert(['area_id' => $area, 'nombre' => $nombre], ['activo' => true]);
            $tema = (int) DB::table('temas')->where('area_id', $area)->where('nombre', $nombre)->value('id');
            for ($i = 0; $i < $cantidad + 2; $i++) {
                $pregunta = $this->crearPregunta($tema, $nombre.' pregunta '.$i, 'intermedio');
                DB::table('alternativas')->where('pregunta_id', $pregunta)->delete();
                foreach (['A', 'B', 'C', 'D', 'E'] as $letra) {
                    DB::table('alternativas')->insert([
                        'pregunta_id' => $pregunta, 'letra' => $letra, 'texto' => 'Alternativa '.$letra,
                        'es_correcta' => $letra === 'A',
                    ]);
                }
            }
        }
    }

    private function iniciar(): int
    {
        return app(IntentoService::class)->iniciar($this->estudiante->id, [
            'tipo' => 'simulacro', 'simulacro_id' => $this->simulacro,
        ])->id;
    }

    private function opcion(int $pregunta, string $letra): int
    {
        return (int) DB::table('alternativas')->where('pregunta_id', $pregunta)->where('letra', $letra)->value('id');
    }

    public function test_recorrido_completo_desde_login_hasta_resultados(): void
    {
        $this->agregarBancoIndependiente();
        $this->post('/login', ['usuario' => 'estudiante', 'password' => 'PruebaIntegracion123!'])
            ->assertRedirect(route('alumno.panel'));
        $this->post(route('examen.independiente'))->assertRedirect();
        $intento = (int) DB::table('intentos')->where('usuario_id', $this->estudiante->id)->value('id');
        $pregunta = app(IntentoService::class)->preguntas($intento)->first();
        Livewire::actingAs($this->estudiante, 'web')->test(Examen::class, ['intento' => $intento])
            ->call('responder', $pregunta->alternativas->first()->id)
            ->call('finalizar')->assertRedirect(route('alumno.resultados', $intento));
        $this->get(route('alumno.resultados', $intento))->assertOk();
    }

    public function test_no_crea_intentos_parciales_si_el_banco_no_alcanza(): void
    {
        DB::table('preguntas')->where('id', $this->preguntas[0])->update(['activo' => false]);
        $this->assertThrows(fn () => $this->iniciar(), ValidationException::class);
        $this->assertDatabaseCount('intentos', 0);
        $this->assertDatabaseCount('respuestas_estudiante', 0);
    }

    public function test_no_sortea_preguntas_sin_una_unica_clave_o_con_numero_incorrecto_de_opciones(): void
    {
        DB::table('alternativas')->where('pregunta_id', $this->preguntas[0])->update(['es_correcta' => false]);
        DB::table('alternativas')->where('id', $this->opcion($this->preguntas[1], 'B'))->update(['es_correcta' => true]);
        DB::table('alternativas')->where('id', $this->opcion($this->preguntas[2], 'D'))->delete();
        $this->assertThrows(fn () => $this->iniciar(), ValidationException::class);
        $this->assertDatabaseCount('intentos', 0);
    }

    public function test_el_sorteo_respeta_cuotas_especificas_y_mixtas_sin_duplicar(): void
    {
        DB::table('preguntas')->where('id', $this->preguntas[0])->update(['nivel' => 'avanzado']);
        DB::table('simulacro_area')->where('simulacro_id', $this->simulacro)->delete();
        foreach ([['mixto', 2], ['avanzado', 1]] as [$nivel, $cantidad]) {
            DB::table('simulacro_area')->insert([
                'simulacro_id' => $this->simulacro, 'area_id' => $this->area,
                'nivel' => $nivel, 'cantidad_preguntas' => $cantidad,
            ]);
        }
        $intento = $this->iniciar();
        $asignadas = DB::table('respuestas_estudiante')->where('intento_id', $intento)->orderBy('orden')->get();
        $this->assertCount(3, $asignadas->pluck('pregunta_id')->unique());
        $this->assertEqualsCanonicalizing($this->preguntas, $asignadas->pluck('pregunta_id')->all());
        $this->assertSame([1, 2, 3], $asignadas->pluck('orden')->all());
    }

    public function test_rechaza_simulacro_inactivo_y_fuera_de_fechas(): void
    {
        foreach ([
            ['activo' => false],
            ['activo' => true, 'fecha_inicio' => now()->addMinute()],
            ['fecha_inicio' => now()->subHour(), 'fecha_fin' => now()],
        ] as $datos) {
            DB::table('simulacros')->where('id', $this->simulacro)->update($datos);
            $this->assertThrows(fn () => $this->iniciar(), ValidationException::class);
        }
        $this->assertDatabaseCount('intentos', 0);
    }

    public function test_otro_estudiante_no_lee_ni_modifica_intentos_o_resultados_ajenos(): void
    {
        $intento = $this->iniciar();
        $this->actingAs($this->otro, 'web')->get(route('examen', $intento))->assertNotFound();
        $this->get(route('alumno.resultados', $intento))->assertNotFound();
        $servicio = app(IntentoService::class);
        $this->assertThrows(fn () => $servicio->obtenerPropio($intento, $this->otro->id), HttpException::class);
        $this->assertThrows(fn () => $servicio->guardarRespuesta($intento, $this->otro->id, [
            'pregunta_id' => $this->preguntas[0], 'alternativa_id' => null,
        ]), HttpException::class);
        $this->assertDatabaseHas('intentos', ['id' => $intento, 'estado' => 'en_curso', 'puntaje_total' => null]);
    }

    public function test_se_puede_cambiar_y_borrar_una_respuesta_pero_no_cruzar_alternativas(): void
    {
        $intento = $this->iniciar();
        $pregunta = $this->preguntas[0];
        foreach (['A', 'B', null] as $letra) {
            $respuesta = app(IntentoService::class)->guardarRespuesta($intento, $this->estudiante->id, [
                'pregunta_id' => $pregunta, 'alternativa_id' => $letra ? $this->opcion($pregunta, $letra) : null,
            ]);
            $this->assertSame($letra ? $this->opcion($pregunta, $letra) : null, $respuesta->alternativa_id);
        }
        $this->assertThrows(fn () => app(IntentoService::class)->guardarRespuesta(
            $intento, $this->estudiante->id, [
                'pregunta_id' => $pregunta, 'alternativa_id' => $this->opcion($this->preguntas[1], 'A'),
            ]
        ), ValidationException::class);
        $this->assertDatabaseCount('respuestas_estudiante', 3);
    }

    public function test_respuesta_fuera_de_tiempo_se_rechaza_y_el_cierre_si_persiste(): void
    {
        $intento = $this->iniciar();
        $this->travel(30)->minutes();
        $this->assertThrows(fn () => app(IntentoService::class)->guardarRespuesta(
            $intento, $this->estudiante->id, [
                'pregunta_id' => $this->preguntas[0], 'alternativa_id' => $this->opcion($this->preguntas[0], 'A'),
            ]
        ), ValidationException::class);
        $this->assertDatabaseHas('intentos', ['id' => $intento, 'estado' => 'enviado_auto', 'puntaje_total' => 0]);
        $this->assertDatabaseHas('respuestas_estudiante', [
            'intento_id' => $intento, 'pregunta_id' => $this->preguntas[0], 'alternativa_id' => null,
        ]);
        $this->assertSame(3, app(ResultadoService::class)->mostrar($intento)['totales']['en_blanco']);
    }

    public function test_consultar_intento_vencido_lo_finaliza_y_califica(): void
    {
        $intento = $this->iniciar();
        $this->travel(31)->minutes();
        $this->assertSame('enviado_auto', app(IntentoService::class)->obtenerPropio($intento, $this->estudiante->id)->estado);
        $this->assertArrayHasKey('totales', app(ResultadoService::class)->mostrar($intento));
    }

    public function test_comando_cierra_y_califica_sin_necesitar_que_el_navegador_siga_abierto(): void
    {
        $intento = $this->iniciar();
        $this->travel(31)->minutes();
        $this->artisan('intentos:cerrar-vencidos')->expectsOutput('Intentos cerrados: 1. Fallos: 0.')->assertSuccessful();
        $this->artisan('intentos:cerrar-vencidos')->expectsOutput('Intentos cerrados: 0. Fallos: 0.')->assertSuccessful();
        $this->assertDatabaseHas('intentos', ['id' => $intento, 'estado' => 'enviado_auto', 'en_blanco' => 3]);
        $this->assertDatabaseCount('resultados_area', 1);
    }

    public function test_una_configuracion_usada_no_se_edita_y_no_se_pierden_respuestas(): void
    {
        $intento = $this->iniciar();
        app(IntentoService::class)->guardarRespuesta($intento, $this->estudiante->id, [
            'pregunta_id' => $this->preguntas[0], 'alternativa_id' => $this->opcion($this->preguntas[0], 'A'),
        ]);
        $datos = [
            'nombre' => 'Configuración cambiada', 'tiempo_limite' => 5, 'total_preguntas' => 3,
            'cantidad_alternativas' => 4, 'puntaje_correcta' => 20, 'puntaje_incorrecta' => -1.125,
            'puntaje_blanco' => 0, 'fecha_inicio' => now()->subHour(), 'fecha_fin' => now()->addHour(),
            'activo' => true, 'areas' => [['area_id' => $this->area, 'nivel' => 'mixto', 'cantidad_preguntas' => 3]],
        ];
        $this->assertThrows(fn () => app(SimulacroService::class)->actualizar($this->simulacro, $datos), ValidationException::class);
        $this->assertDatabaseHas('respuestas_estudiante', [
            'intento_id' => $intento, 'alternativa_id' => $this->opcion($this->preguntas[0], 'A'),
        ]);
    }

    public function test_fallo_al_calificar_no_deja_finalizacion_ni_resultados_parciales(): void
    {
        $intento = $this->iniciar();
        DB::table('alternativas')->where('pregunta_id', $this->preguntas[0])->update(['es_correcta' => false]);
        $this->assertThrows(fn () => app(IntentoService::class)->finalizar($intento, $this->estudiante->id), ValidationException::class);
        $this->assertDatabaseHas('intentos', ['id' => $intento, 'estado' => 'en_curso', 'puntaje_total' => null]);
        $this->assertDatabaseCount('resultados_area', 0);
        $this->assertSame(0, DB::table('respuestas_estudiante')->whereNotNull('puntaje_obtenido')->count());
    }

    public function test_el_sorteo_conserva_la_secuencia_de_bloques(): void
    {
        $verbal = DB::table('areas')->insertGetId(['nombre' => 'Verbal', 'bloque' => 'habilidad_verbal', 'activo' => true]);
        $tema = DB::table('temas')->insertGetId(['area_id' => $verbal, 'nombre' => 'Lectura', 'activo' => true]);
        DB::table('preguntas')->where('id', $this->preguntas[0])->update(['tema_id' => $tema]);
        DB::table('simulacro_area')->where('simulacro_id', $this->simulacro)->update(['cantidad_preguntas' => 2]);
        DB::table('simulacro_area')->insert([
            'simulacro_id' => $this->simulacro, 'area_id' => $verbal, 'nivel' => 'mixto', 'cantidad_preguntas' => 1,
        ]);
        $intento = $this->iniciar();
        $asignadas = app(IntentoService::class)->preguntas($intento);
        $this->assertSame($this->preguntas[0], $asignadas->first()->id);
    }

    public function test_area_de_postulacion_se_comprueba_con_el_perfil_y_no_con_un_id_enviado(): void
    {
        $areaAjena = (int) DB::table('areas_postulacion')->where('codigo', 'E')->value('id');
        DB::table('area_postulacion_simulacro')->where('simulacro_id', $this->simulacro)->delete();
        DB::table('area_postulacion_simulacro')->insert([
            'simulacro_id' => $this->simulacro, 'area_postulacion_id' => $areaAjena,
        ]);
        $this->assertThrows(fn () => app(IntentoService::class)->iniciar(
            $this->estudiante->id, ['tipo' => 'simulacro', 'simulacro_id' => $this->simulacro, 'area_id' => $areaAjena]
        ), ValidationException::class);
        $this->assertDatabaseCount('intentos', 0);
    }

    public function test_pregunta_existente_pero_ajena_al_sorteo_no_se_puede_responder(): void
    {
        $intento = $this->iniciar();
        $ajena = $this->crearPregunta($this->tema, 'Otra pregunta');
        $this->assertThrows(fn () => app(IntentoService::class)->guardarRespuesta(
            $intento, $this->estudiante->id, ['pregunta_id' => $ajena, 'alternativa_id' => null]
        ), ValidationException::class);
        $this->assertDatabaseCount('respuestas_estudiante', 3);
    }

    public function test_se_conserva_el_puntaje_negativo_de_las_penalizaciones(): void
    {
        $intento = $this->iniciar();
        foreach ($this->preguntas as $pregunta) {
            app(IntentoService::class)->guardarRespuesta($intento, $this->estudiante->id, [
                'pregunta_id' => $pregunta, 'alternativa_id' => $this->opcion($pregunta, 'B'),
            ]);
        }
        app(IntentoService::class)->finalizar($intento, $this->estudiante->id);
        $this->assertSame(-3.375, app(ResultadoService::class)->mostrar($intento)['totales']['puntaje_total']);
        $this->assertSame(3, app(ResultadoService::class)->mostrar($intento)['totales']['incorrectas']);
    }
}
