<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Services\IntentoService;
use App\Support\PerfilExamenCni;
use Database\Seeders\AreaPostulacionSeeder;
use Database\Seeders\CarreraSeeder;
use Database\Seeders\SimulacrosCincoAreasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CincoAreasMariaDBTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AreaPostulacionSeeder::class);
        $this->seed(CarreraSeeder::class);
        $this->seed(SimulacrosCincoAreasDemoSeeder::class);
    }

    private function crearBancoIndependiente(): void
    {
        foreach (PerfilExamenCni::CURSOS as $prefijo => [$nombre, $bloque]) {
            DB::table('areas')->updateOrInsert(['nombre' => $nombre], ['bloque' => $bloque, 'activo' => true]);
            $area = (int) DB::table('areas')->where('nombre', $nombre)->value('id');
            DB::table('temas')->updateOrInsert(['area_id' => $area, 'nombre' => $nombre], ['activo' => true]);
            $tema = (int) DB::table('temas')->where('area_id', $area)->where('nombre', $nombre)->value('id');
            $cantidad = max(array_map(fn ($d) => $d[$prefijo] ?? 0, PerfilExamenCni::DISTRIBUCION)) + 5;
            for ($i = 0; $i < $cantidad; $i++) {
                $pregunta = DB::table('preguntas')->insertGetId([
                    'tema_id' => $tema, 'enunciado' => $nombre.' pregunta '.$i,
                    'nivel' => 'intermedio', 'solucion' => 'Solución', 'activo' => true,
                ]);
                foreach (['A', 'B', 'C', 'D', 'E'] as $letra) {
                    DB::table('alternativas')->insert([
                        'pregunta_id' => $pregunta, 'letra' => $letra,
                        'texto' => 'Alternativa '.$letra, 'es_correcta' => $letra === 'A',
                    ]);
                }
            }
        }
    }

    public function test_usa_mariadb_real_cuando_ci_lo_exige(): void
    {
        if (env('CNI_EXPECT_DB_DRIVER') === 'mysql') {
            $this->assertSame('mysql', DB::connection()->getDriverName());
            $this->assertSame('cni_test', DB::connection()->getDatabaseName());
        } else {
            $this->assertNotEmpty(DB::connection()->getDatabaseName());
        }
    }

    public function test_los_cinco_simulacros_tienen_cuotas_distintas_y_una_sola_area_asignada(): void
    {
        $this->assertSame(5, DB::table('simulacros')
            ->where('nombre', 'like', SimulacrosCincoAreasDemoSeeder::PREFIJO.'%')->count());

        $vistas = [];
        foreach (['A', 'B', 'C', 'D', 'E'] as $codigo) {
            $simulacro = DB::table('simulacros')
                ->where('nombre', SimulacrosCincoAreasDemoSeeder::PREFIJO.$codigo)->first();
            $this->assertNotNull($simulacro);
            $this->assertSame(20, (int) $simulacro->total_preguntas);
            $this->assertSame(1, DB::table('area_postulacion_simulacro')
                ->where('simulacro_id', $simulacro->id)->count());
            $this->assertSame($codigo, DB::table('area_postulacion_simulacro as aps')
                ->join('areas_postulacion as ap', 'ap.id', '=', 'aps.area_postulacion_id')
                ->where('aps.simulacro_id', $simulacro->id)->value('ap.codigo'));

            $cantidades = DB::table('simulacro_area as sa')
                ->join('areas as a', 'a.id', '=', 'sa.area_id')
                ->where('sa.simulacro_id', $simulacro->id)
                ->orderBy('a.nombre')->pluck('sa.cantidad_preguntas', 'a.nombre')->all();
            $this->assertSame(20, array_sum($cantidades));
            $vistas[$codigo] = $cantidades;
        }
        $this->assertGreaterThan($vistas['E']['Matemática'],
            $vistas['C']['Matemática']);
        $this->assertGreaterThan($vistas['C']['Razonamiento Verbal'],
            $vistas['E']['Razonamiento Verbal']);
        $this->assertNotEquals($vistas['C'], $vistas['E']);
    }

    public function test_login_area_guardada_examen_y_resultados_del_alumno_con_datos_reales(): void
    {
        $this->crearBancoIndependiente();
        $alumno = Usuario::create([
            'nombres' => 'Estudiante', 'apellidos' => 'Integración',
            'usuario' => 'alumno_test', 'password' => 'ClaveCNI2026!',
            'rol' => 'estudiante', 'activo' => true,
        ]);

        $this->post('/login', ['usuario' => 'alumno_test', 'password' => 'ClaveCNI2026!'])
            ->assertRedirect(route('alumno.elegir-area'));

        $ingenieria = DB::table('areas_postulacion')->where('codigo', 'C')->value('id');
        $carrera = DB::table('carreras')->where('area_postulacion_id', $ingenieria)->value('id');
        $this->post(route('alumno.area.guardar'), [
            'area_id' => $ingenieria,
            'carrera_id' => $carrera,
        ])
            ->assertRedirect(route('alumno.panel'));

        $this->assertDatabaseHas('usuarios', [
            'id' => $alumno->id,
            'area_postulacion_id' => $ingenieria,
            'carrera_id' => $carrera,
        ]);
        $this->get(route('alumno.panel'))->assertOk()->assertSee('Dar examen');

        $respuesta = $this->post(route('examen.independiente'));
        $intento = DB::table('intentos')->where('usuario_id', $alumno->id)->first();
        $this->assertSame(100, (int) $intento->total_preguntas);
        $respuesta->assertRedirect(route('examen', $intento->id));
        $this->get(route('examen', $intento->id))->assertOk();

        $pregunta = app(IntentoService::class)->preguntas($intento->id)->first();
        app(IntentoService::class)->guardarRespuesta($intento->id, $alumno->id, [
            'pregunta_id' => $pregunta->id,
            'alternativa_id' => $pregunta->alternativas[0]->id,
        ]);
        app(IntentoService::class)->finalizar($intento->id, $alumno->id);

        $this->get(route('alumno.resultados', $intento->id))
            ->assertOk()->assertSee('Resultados de tu examen')
            ->assertSee('Resultados por asignatura');

        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', ['usuario' => 'alumno_test', 'password' => 'ClaveCNI2026!'])
            ->assertRedirect(route('alumno.panel'));
        $this->get(route('alumno.panel'))->assertOk()->assertSee('Dar examen');
    }
}
