<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Database\Seeders\AreaPostulacionSeeder;
use Database\Seeders\CarreraSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrientacionAlumnoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AreaPostulacionSeeder::class);
        $this->seed(CarreraSeeder::class);
    }

    private function alumno(string $nombre, ?int $carreraId = null): Usuario
    {
        return Usuario::create([
            'nombres' => $nombre, 'apellidos' => 'CNI', 'usuario' => $nombre,
            'password' => 'ClaveCNI2026!', 'rol' => 'estudiante', 'activo' => true,
            'carrera_id' => $carreraId,
        ]);
    }

    private function area(string $codigo): int
    {
        return DB::table('areas_postulacion')->where('codigo', $codigo)->value('id');
    }

    private function carrera(string $nombre): int
    {
        return DB::table('carreras')->where('nombre', $nombre)->value('id');
    }

    public function test_primer_login_ofrece_cinco_areas(): void
    {
        $this->assertSame(5, DB::table('areas_postulacion')->count());
        $this->alumno('primero');
        $this->post('/login', ['usuario' => 'primero', 'password' => 'ClaveCNI2026!'])
            ->assertRedirect(route('alumno.elegir-area'));
        $this->get(route('alumno.elegir-area'))->assertOk()
            ->assertSee('Ingenierías')->assertSee('Ciencias Básicas')
            ->assertSee('Humanidades y Ciencias Jurídicas y Sociales')
            ->assertSee('name="carrera_id"', false)->assertSee('Elige una carrera');
        $this->get(route('alumno.panel'))->assertRedirect(route('alumno.elegir-area'));
        $this->get('/panel')->assertRedirect(route('alumno.panel'));
    }

    public function test_seleccion_de_area_abre_panel(): void
    {
        $alumno = $this->alumno('nuevo');
        $this->actingAs($alumno, 'web');
        $this->post(route('alumno.area.guardar'), ['area_id' => $this->area('C')])
            ->assertSessionHasErrors('carrera_id');
        $this->assertDatabaseHas('usuarios', [
            'id' => $alumno->id, 'area_postulacion_id' => null, 'carrera_id' => null,
        ]);
        $this->post(route('alumno.area.guardar'), [
            'area_id' => $this->area('C'),
            'carrera_id' => $this->carrera('Ingeniería de Sistemas'),
        ])->assertRedirect(route('alumno.panel'));
        $this->get(route('alumno.panel'))->assertOk()
            ->assertSee('Ingenierías')->assertSee('Dar examen')
            ->assertDontSee('Medicina Humana');
        $this->assertDatabaseHas('usuarios', [
            'id' => $alumno->id,
            'area_postulacion_id' => $this->area('C'),
            'carrera_id' => $this->carrera('Ingeniería de Sistemas'),
        ]);
        $this->get(route('alumno.panel'))->assertOk()
            ->assertSee('Ingeniería de Sistemas');
        $this->get(route('alumno.elegir-area'))->assertRedirect(route('alumno.panel'));
    }

    public function test_carrera_ajena_y_area_inactiva_son_rechazadas(): void
    {
        $this->actingAs($this->alumno('valida'), 'web');
        $this->post(route('alumno.area.guardar'), [
            'area_id' => $this->area('E'),
            'carrera_id' => $this->carrera('Ingeniería de Sistemas'),
        ])->assertSessionHasErrors('carrera_id');
        $this->assertDatabaseHas('usuarios', [
            'usuario' => 'valida',
            'area_postulacion_id' => null,
            'carrera_id' => null,
        ]);

        // Una segunda cuenta aún no ha elegido área; se validan entradas inválidas.
        $this->actingAs($this->alumno('sin_area_todavia'), 'web');
        DB::table('areas_postulacion')->where('codigo', 'A')->update(['activo' => false]);
        $this->post(route('alumno.area.guardar'), ['area_id' => $this->area('A')])
            ->assertSessionHasErrors('area_id');
        $this->post(route('alumno.area.guardar'), ['area_id' => 99999])
            ->assertSessionHasErrors('area_id');
    }

    public function test_area_persiste_entre_sesiones_y_no_puede_reemplazarse(): void
    {
        $alumno = $this->alumno('persistente');
        DB::table('usuarios')->where('id', $alumno->id)->update(['area_postulacion_id' => $this->area('C')]);
        $this->post('/login', ['usuario' => 'persistente', 'password' => 'ClaveCNI2026!'])
            ->assertRedirect(route('alumno.panel'));
        $this->get(route('alumno.panel'))->assertOk()->assertSee('panel-alumno.css');
        $this->get(route('alumno.inicio'))->assertRedirect(route('alumno.panel'));
        $this->post(route('alumno.area.guardar'), ['area_id' => $this->area('C')])->assertForbidden();
        $this->assertDatabaseHas('usuarios', ['id' => $alumno->id, 'area_postulacion_id' => $this->area('C')]);
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', ['usuario' => 'persistente', 'password' => 'ClaveCNI2026!'])
            ->assertRedirect(route('alumno.panel'));
    }

    public function test_un_alumno_no_ve_resultados_ajenos(): void
    {
        $dueno = $this->alumno('dueno');
        $otro = $this->alumno('otro');
        $id = DB::table('intentos')->insertGetId([
            'usuario_id' => $dueno->id, 'tipo' => 'practica',
            'fecha_inicio' => now(), 'estado' => 'en_curso', 'total_preguntas' => 0,
        ]);
        $this->actingAs($otro, 'web')->get(route('alumno.resultados', $id))->assertNotFound();
        $docente = Usuario::create([
            'nombres' => 'Docente', 'apellidos' => 'CNI', 'usuario' => 'docente_x',
            'password' => 'ClaveCNI2026!', 'rol' => 'docente', 'activo' => true,
        ]);
        $this->actingAs($docente, 'web')->get(route('alumno.panel'))->assertForbidden();
    }

    public function test_url_del_examen_no_permite_saltarse_la_eleccion_de_area(): void
    {
        $alumno = $this->alumno('sin_area');
        $this->actingAs($alumno, 'web')->post(route('examen.independiente'))
            ->assertRedirect(route('alumno.elegir-area'));
    }

    public function test_elegir_area_una_vez_muestra_panel_y_recuerda_area_y_carrera(): void
    {
        $estudiante = $this->alumno('primer_ingreso');
        $this->post('/login', ['usuario' => 'primer_ingreso', 'password' => 'ClaveCNI2026!'])
            ->assertRedirect(route('alumno.elegir-area'));
        $this->get(route('alumno.elegir-area'))->assertOk()
            ->assertSee('selector-page__grid')->assertSee('area-opcion');

        $this->post(route('alumno.area.guardar'), [
            'area_id' => $this->area('C'),
            'carrera_id' => $this->carrera('Ingeniería de Sistemas'),
        ])->assertRedirect(route('alumno.panel'));
        $this->assertDatabaseHas('usuarios', [
            'id' => $estudiante->id,
            'area_postulacion_id' => $this->area('C'),
            'carrera_id' => $this->carrera('Ingeniería de Sistemas'),
        ]);
        $this->get(route('alumno.panel'))->assertOk()->assertSee('Ingenierías')
            ->assertSee('Dar examen');
        $this->get(route('alumno.elegir-area'))->assertRedirect(route('alumno.panel'));
        $this->post('/logout')->assertRedirect('/login');

        $this->post('/login', ['usuario' => 'primer_ingreso', 'password' => 'ClaveCNI2026!'])
            ->assertRedirect(route('alumno.panel'));
        $this->get(route('alumno.panel'))->assertOk()->assertSee('Ingenierías')
            ->assertSee('Dar examen');
        $this->post(route('alumno.area.guardar'), ['area_id' => $this->area('E')])->assertForbidden();
    }

    public function test_alumno_sin_carrera_debe_elegir_area_y_carrera_antes_de_iniciar_examen(): void
    {
        $alumno = $this->alumno('sistemas');

        $this->actingAs($alumno, 'web')
            ->post(route('examen.independiente'))
            ->assertRedirect(route('alumno.elegir-area'));

        $this->assertDatabaseHas('usuarios', [
            'id' => $alumno->id,
            'area_postulacion_id' => null,
            'carrera_id' => null,
        ]);
        $this->assertDatabaseCount('intentos', 0);
    }

    public function test_seeder_no_reasigna_codigos_legados_sin_migracion(): void
    {
        DB::table('areas_postulacion')->where('codigo', 'B')->update(['nombre' => 'Ingenierías (catálogo legado)']);
        $this->expectException(\RuntimeException::class);
        $this->seed(AreaPostulacionSeeder::class);
    }
}
