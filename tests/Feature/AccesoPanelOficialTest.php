<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Support\PerfilExamenCni;
use Database\Seeders\AreaPostulacionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Integración del acceso del panel oficial al examen y al administrador.
 * No usa contraseñas ni datos reales.
 */
class AccesoPanelOficialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cni.alumno_areas_enabled' => true,
            'cni.administracion_academica_enabled' => true,
        ]);

        $this->seed(AreaPostulacionSeeder::class);
    }

    private function usuario(string $rol, string $codigo = 'B'): Usuario
    {
        return Usuario::create([
            'nombres' => 'Prueba',
            'apellidos' => 'Panel Oficial',
            'usuario' => uniqid($rol.'_'),
            'password' => 'SoloPruebaLocal2026!',
            'rol' => $rol,
            'activo' => true,
            'area_postulacion_id' => $rol === 'estudiante'
                ? DB::table('areas_postulacion')->where('codigo', $codigo)->value('id')
                : null,
        ]);
    }

    private function bancoIndependiente(): void
    {
        foreach (PerfilExamenCni::CURSOS as [$nombre, $bloque]) {
            $area = DB::table('areas')->insertGetId(['nombre' => $nombre, 'bloque' => $bloque, 'activo' => true]);
            $tema = DB::table('temas')->insertGetId(['area_id' => $area, 'nombre' => $nombre, 'activo' => true]);
            for ($i = 0; $i < 30; $i++) {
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

    public function test_alumno_inicia_examen_independiente_desde_el_boton_de_su_portada(): void
    {
        $alumno = $this->usuario('estudiante', 'B');
        $this->bancoIndependiente();

        $this->actingAs($alumno, 'web')->get(route('alumno.panel'))
            ->assertOk()
            ->assertSee('Dar examen')
            ->assertSee(route('examen.independiente'), false);

        $respuesta = $this->post(route('examen.independiente'));
        $intento = DB::table('intentos')->where('usuario_id', $alumno->id)->first();

        $this->assertNotNull($intento);
        $this->assertSame('en_curso', $intento->estado);
        $respuesta->assertRedirect(route('examen', ['intento' => $intento->id]));
        $this->post(route('examen.independiente'))->assertRedirect(route('examen', ['intento' => $intento->id]));
        $this->assertSame(1, DB::table('intentos')->where('usuario_id', $alumno->id)->count());
    }

    public function test_panel_superadmin_esta_disponible_solo_para_rol_admin(): void
    {
        $admin = $this->usuario('admin');
        // admin.inicio redirige intencionalmente a admin.subtemas.index (commit c498761).
        $this->actingAs($admin, 'web')
            ->get(route('admin.inicio'))
            ->assertRedirect(route('admin.subtemas.index'));

        $this->followingRedirects()
            ->get(route('admin.inicio'))
            ->assertOk()
            ->assertSee('Banco de preguntas');

        $estudiante = $this->usuario('estudiante');
        $this->actingAs($estudiante, 'web')
            ->get(route('admin.inicio'))->assertForbidden();
    }

    public function test_panel_superadmin_respeta_bandera_de_configuracion(): void
    {
        $admin = $this->usuario('admin');
        config(['cni.administracion_academica_enabled' => false]);

        $this->actingAs($admin, 'web')
            ->get(route('admin.inicio'))->assertNotFound();
    }
}
