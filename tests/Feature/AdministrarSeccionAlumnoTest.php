<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Database\Seeders\SeccionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdministrarSeccionAlumnoTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_puede_asignar_seccion_a_un_alumno_existente_sin_modificar_su_perfil(): void
    {
        $this->seed(SeccionSeeder::class);

        $admin = Usuario::create([
            'usuario' => 'admin_seccion_test',
            'nombres' => 'Admin',
            'apellidos' => 'Prueba',
            'password' => 'ClaveCNI2026!',
            'rol' => 'admin',
            'activo' => true,
        ]);

        $alumno = Usuario::create([
            'usuario' => 'alumno_seccion_test',
            'nombres' => 'Alumno',
            'apellidos' => 'Prueba',
            'password' => 'ClaveAlumno2026!',
            'rol' => 'estudiante',
            'activo' => true,
            'area_postulacion_id' => null,
            'carrera_id' => null,
        ]);

        $seccionId = DB::table('secciones')
            ->where('grado', '5to')
            ->where('nombre', 'A')
            ->value('id');

        $this->actingAs($admin, 'web')
            ->patch(route('admin.alumnos.seccion', $alumno), ['seccion_id' => $seccionId])
            ->assertRedirect(route('admin.alumnos.index'));

        $this->assertDatabaseHas('usuarios', [
            'id' => $alumno->id,
            'seccion_id' => $seccionId,
            'area_postulacion_id' => null,
            'carrera_id' => null,
            'rol' => 'estudiante',
        ]);
    }

    public function test_un_estudiante_no_puede_asignar_secciones(): void
    {
        $this->seed(SeccionSeeder::class);

        $estudiante = Usuario::create([
            'usuario' => 'alumno_sin_permiso',
            'nombres' => 'Alumno',
            'apellidos' => 'Prueba',
            'password' => 'ClaveAlumno2026!',
            'rol' => 'estudiante',
            'activo' => true,
        ]);

        $objetivo = Usuario::create([
            'usuario' => 'alumno_objetivo',
            'nombres' => 'Otro',
            'apellidos' => 'Alumno',
            'password' => 'ClaveAlumno2026!',
            'rol' => 'estudiante',
            'activo' => true,
        ]);

        $seccionId = DB::table('secciones')->where('nombre', 'A')->where('grado', '5to')->value('id');

        $this->actingAs($estudiante, 'web')
            ->patch(route('admin.alumnos.seccion', $objetivo), ['seccion_id' => $seccionId])
            ->assertForbidden();

        $this->assertDatabaseHas('usuarios', [
            'id' => $objetivo->id,
            'seccion_id' => null,
        ]);
    }
}
