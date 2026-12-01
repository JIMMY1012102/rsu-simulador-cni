<?php

namespace Tests\Feature;

use App\Livewire\Docente\CalificacionesSalon;
use App\Livewire\Docente\PanelDocente;
use App\Models\Seccion;
use App\Models\Usuario;
use App\Services\Docente\ResultadosSeccionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class SeccionesDocenteTest extends TestCase
{
    use RefreshDatabase;

    private array $docentes = [];

    private array $alumnos = [];

    private array $intentos = [];

    protected function setUp(): void
    {
        parent::setUp();

        $simulacro = DB::table('simulacros')->insertGetId([
            'nombre' => 'Evaluación CNI',
            'tiempo_limite' => 30,
            'fecha_inicio' => now()->subDay(),
            'fecha_fin' => now()->addDay(),
            'activo' => true,
        ]);

        foreach (['A', 'B', 'C', 'D'] as $letra) {
            $seccion = Seccion::create(['nombre' => $letra, 'grado' => '5to', 'activo' => true]);
            $this->docentes[$letra] = $this->usuario('docente_'.strtolower($letra), 'docente', $seccion->id);
            $this->alumnos[$letra] = $this->usuario('alumno_'.strtolower($letra), 'estudiante', $seccion->id);

            $this->intentos[$letra] = DB::table('intentos')->insertGetId([
                'usuario_id' => $this->alumnos[$letra]->id,
                'simulacro_id' => $simulacro,
                'tipo' => 'simulacro',
                'fecha_inicio' => now(),
                'fecha_fin' => now(),
                'estado' => 'finalizado',
                'total_preguntas' => 1,
                'puntaje_total' => match ($letra) {
                    'A' => 10, 'B' => 20, 'C' => 30, 'D' => 40,
                },
            ]);
        }
    }

    private function usuario(string $nombre, string $rol, ?int $seccionId): Usuario
    {
        return Usuario::create([
            'nombres' => 'Persona',
            'apellidos' => strtoupper($nombre),
            'usuario' => $nombre,
            'password' => 'TestDocente123!',
            'rol' => $rol,
            'seccion_id' => $seccionId,
            'activo' => true,
        ]);
    }

    public function test_cada_docente_solo_ve_su_seccion_y_sus_alumnos(): void
    {
        foreach (['A', 'B', 'C', 'D'] as $letra) {
            $componente = Livewire::actingAs($this->docentes[$letra], 'web')
                ->test(CalificacionesSalon::class)
                ->assertSee('5.º '.$letra)
                ->assertSee(strtoupper('alumno_'.strtolower($letra)));

            foreach (['A', 'B', 'C', 'D'] as $otra) {
                if ($otra !== $letra) {
                    $componente->assertDontSee(strtoupper('alumno_'.strtolower($otra)));
                }
            }
        }
    }

    public function test_alumnos_sin_intentos_aparecen_en_la_tabla(): void
    {
        $sinIntento = $this->usuario('sin_examen', 'estudiante', $this->docentes['A']->seccion_id);

        Livewire::actingAs($this->docentes['A'], 'web')
            ->test(CalificacionesSalon::class)
            ->assertSee(strtoupper($sinIntento->usuario))
            ->assertSee('Sin simulacros rendidos')
            ->assertSee('10.000');
    }

    public function test_servicio_y_vista_listan_solo_resultados_de_la_seccion_del_docente(): void
    {
        $servicio = app(ResultadosSeccionService::class);
        $resultados = $servicio->resultados($this->docentes['A']);
        $this->assertCount(1, $resultados);
        $this->assertSame($this->intentos['A'], $resultados->first()->intento_id);
        $vista = $this->actingAs($this->docentes['A'], 'web')->get(route('docente.calificaciones'))->assertOk();
        $vista->assertSee(strtoupper('alumno_a'))->assertDontSee(strtoupper('alumno_b'));
    }

    public function test_servicio_no_incluye_intentos_de_otra_seccion(): void
    {
        $servicio = app(ResultadosSeccionService::class);
        $desdeA = $servicio->resultados($this->docentes['A'])->pluck('intento_id')->all();
        $desdeB = $servicio->resultados($this->docentes['B'])->pluck('intento_id')->all();
        $this->assertContains($this->intentos['A'], $desdeA);
        $this->assertNotContains($this->intentos['B'], $desdeA);
        $this->assertContains($this->intentos['B'], $desdeB);
        $this->assertNotContains($this->intentos['A'], $desdeB);
    }

    public function test_docente_sin_seccion_no_accede_a_resultados_de_otros(): void
    {
        $sinSeccion = $this->usuario('sin_seccion', 'docente', null);
        Livewire::actingAs($sinSeccion, 'web')
            ->test(CalificacionesSalon::class)
            ->assertSee('no tiene una sección activa')
            ->assertDontSee('ALUMNO_A');

        $this->assertFalse(app(ResultadosSeccionService::class)->tieneSeccionActiva($sinSeccion));
        $this->actingAs($sinSeccion, 'web')->get(route('docente.calificaciones'))
            ->assertOk()->assertDontSee('ALUMNO_A');
    }

    public function test_seccion_inactiva_impide_ver_alumnos_y_resultados(): void
    {
        Seccion::whereKey($this->docentes['A']->seccion_id)->update(['activo' => false]);

        Livewire::actingAs($this->docentes['A'], 'web')
            ->test(CalificacionesSalon::class)
            ->assertDontSee('ALUMNO_A');

        $this->assertFalse(app(ResultadosSeccionService::class)->tieneSeccionActiva($this->docentes['A']));
        $this->actingAs($this->docentes['A'], 'web')->get(route('docente.calificaciones'))
            ->assertOk()->assertDontSee('ALUMNO_A');
    }

    public function test_estudiante_no_puede_abrir_el_panel_docente(): void
    {
        $this->actingAs($this->alumnos['A'], 'web')->get('/docente')->assertForbidden();
        $this->get('/docente/calificaciones')->assertForbidden();
    }

    public function test_login_docente_redirige_al_panel_compartido(): void
    {
        foreach (['A', 'B', 'C', 'D'] as $letra) {
            $this->post('/login', [
                'usuario' => $this->docentes[$letra]->usuario,
                'password' => 'TestDocente123!',
            ])->assertRedirect('/docente');

            $this->get('/docente')->assertOk();
            $this->post('/logout')->assertRedirect('/login');
        }
    }

    public function test_asistente_consulta_gemini_y_conserva_contexto_entre_preguntas(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Prueba una actividad guiada en grupos pequeños.']]],
                ]],
            ]),
        ]);
        config([
            'services.gemini.key' => 'test-key',
            'services.gemini.model' => 'gemini-3.8-flash',
            'services.gemini.url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);

        // El botón lanzador dice "Asistente IA" (commit c7779ca rediseñó el drawer de Davis).
        $this->actingAs($this->docentes['A'], 'web')->get('/docente')
            ->assertOk()->assertSee('Asistente IA');

        $componente = Livewire::actingAs($this->docentes['A'], 'web')
            ->test(PanelDocente::class)
            ->call('abrirAsistente')
            ->set('pregunta', '¿Cómo refuerzo comprensión lectora?')
            ->call('enviarPregunta')
            ->assertSee('Prueba una actividad guiada en grupos pequeños.')
            ->assertSet('pregunta', '');

        $componente->set('pregunta', '¿Puedes darme un ejemplo?')
            ->call('enviarPregunta')
            ->assertSee('Prueba una actividad guiada en grupos pequeños.');

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/models/gemini-3.8-flash:generateContent')
            && str_contains($request['contents'][0]['parts'][0]['text'], '¿Cómo refuerzo comprensión lectora?')
            && str_contains($request['contents'][0]['parts'][0]['text'], 'resultados_por_area'));
        Http::assertSent(fn ($request) => count($request['contents']) === 3
            && $request['contents'][0]['role'] === 'user'
            && $request['contents'][1]['role'] === 'model'
            && $request['contents'][2]['role'] === 'user');
    }

    public function test_asistente_muestra_error_de_conexion_y_permite_nueva_conversacion(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::failedConnection(),
        ]);
        config([
            'services.gemini.key' => 'test-key',
            'services.gemini.model' => 'gemini-3.8-flash',
            'services.gemini.url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);
        RateLimiter::clear('asistente-docente:'.$this->docentes['A']->id);

        // El error solo se renderiza cuando el drawer está abierto (commit c7779ca).
        // AsistenteDocenteService envuelve ConnectionException en RuntimeException,
        // por lo que PanelDocente usa el mensaje del bloque default del match.
        Livewire::actingAs($this->docentes['A'], 'web')
            ->test(PanelDocente::class)
            ->call('abrirAsistente')
            ->set('pregunta', 'Dame una estrategia de aprendizaje.')
            ->call('enviarPregunta')
            ->assertSee('Gemini no pudo responder en este momento.')
            ->call('nuevaConversacion')
            ->assertSet('mensajes', [])
            ->assertHasNoErrors();
    }
}
