<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Services\SimulacroService;
use Database\Seeders\AreaPostulacionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SimulacrosModuleTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $docente;

    private Usuario $estudiante;

    private array $areas;

    private array $areasPostulacion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-20 09:00:00'));

        $this->docente = $this->crearUsuario('docente');
        $this->estudiante = $this->crearUsuario('estudiante');

        $this->areas = [
            DB::table('areas')->insertGetId(['nombre' => 'Razonamiento Verbal', 'bloque' => 'habilidad_verbal', 'activo' => true]),
            DB::table('areas')->insertGetId(['nombre' => 'Álgebra', 'bloque' => 'conocimientos', 'activo' => true]),
        ];

        // Siempre utilizar los cinco códigos aprobados; no inventar A/B históricos.
        $this->seed(AreaPostulacionSeeder::class);
        $this->areasPostulacion = [
            (int) DB::table('areas_postulacion')->where('codigo', 'A')->value('id'),
            (int) DB::table('areas_postulacion')->where('codigo', 'C')->value('id'),
        ];
    }

    private function crearUsuario(string $rol): Usuario
    {
        return Usuario::create([
            'nombres' => 'Prueba',
            'apellidos' => ucfirst($rol),
            'usuario' => $rol.'_'.uniqid(),
            'password' => 'secreto123',
            'rol' => $rol,
            'activo' => true,
        ]);
    }

    private function datosValidos(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Simulacro CNI 1',
            'tiempo_limite' => 120,
            'total_preguntas' => 10,
            'fecha_inicio' => '2026-10-20 08:00:00',
            'fecha_fin' => '2026-10-20 12:00:00',
            'areas' => [
                ['area_id' => $this->areas[0], 'nivel' => 'basico', 'cantidad_preguntas' => 6],
                ['area_id' => $this->areas[1], 'nivel' => 'mixto', 'cantidad_preguntas' => 4],
            ],
            'areas_postulacion' => $this->areasPostulacion,
        ], $cambios);
    }

    public function test_estudiante_solo_ve_simulacros_activos(): void
    {
        $activo = app(SimulacroService::class)->crear($this->datosValidos(), $this->docente);
        app(SimulacroService::class)->crear($this->datosValidos(['nombre' => 'Borrador']), $this->docente);
        DB::table('simulacros')->where('nombre', 'Borrador')->update(['activo' => false]);

        $listados = app(SimulacroService::class)->listar($this->estudiante);
        $this->assertCount(1, $listados);
        $this->assertSame($activo['id'], $listados->first()['id']);
    }

    public function test_catalogo_demo_coincide_con_las_cinco_areas_aprobadas(): void
    {
        $this->assertSame([
            'A' => 'Ciencias de la Salud',
            'B' => 'Ciencias Básicas',
            'C' => 'Ingenierías',
            'D' => 'Ciencias Económicas y de la Gestión',
            'E' => 'Humanidades y Ciencias Jurídicas y Sociales',
        ], DB::table('areas_postulacion')->orderBy('codigo')->pluck('nombre', 'codigo')->all());
    }

    public function test_servicio_impide_cuotas_inconsistentes_sin_pasarlas_por_form_request(): void
    {
        $datos = $this->datosValidos(['total_preguntas' => 11]);

        try {
            app(SimulacroService::class)->crear($datos, $this->docente);
            $this->fail('El servicio no debe permitir distribuciones inconsistentes.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('areas', $exception->errors());
        }

        $this->assertDatabaseCount('simulacros', 0);
        $this->assertDatabaseCount('simulacro_area', 0);
    }

    public function test_servicio_no_permite_repetir_asignatura_y_nivel(): void
    {
        $datos = $this->datosValidos([
            'areas' => [
                ['area_id' => $this->areas[0], 'nivel' => 'mixto', 'cantidad_preguntas' => 6],
                ['area_id' => $this->areas[0], 'nivel' => 'mixto', 'cantidad_preguntas' => 4],
            ],
        ]);

        try {
            app(SimulacroService::class)->crear($datos, $this->docente);
            $this->fail('El servicio no debe duplicar una cuota por asignatura y nivel.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('areas', $exception->errors());
        }

        $this->assertDatabaseCount('simulacros', 0);
    }
}
