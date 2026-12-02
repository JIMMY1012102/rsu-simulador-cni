<?php

namespace Tests\Feature;

use App\Models\Seccion;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AsistenteRegistroAlumnoTest extends TestCase
{
    use RefreshDatabase;

    private Seccion $seccion;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cni.administracion_academica_enabled' => true]);
        $this->seccion = Seccion::create(['nombre' => 'A', 'grado' => '5to', 'activo' => true]);
        config(['asistente.enabled' => true, 'asistente.url' => 'http://agente.test/chat', 'asistente.token' => 'secreto']);
    }

    private function usuario(string $rol): Usuario
    {
        return Usuario::create([
            'nombres' => 'Usuario', 'apellidos' => 'Prueba', 'usuario' => $rol.'_'.uniqid(),
            'password' => 'password', 'rol' => $rol, 'activo' => true,
        ]);
    }

    private function propuesta(array $cambios = []): array
    {
        return array_replace_recursive([
            'tipo' => 'crear_alumnos',
            'datos' => [['dni' => '12345678', 'apellidos' => 'Pérez', 'nombres' => 'Juan', 'grado' => '5to', 'seccion' => 'A']],
        ], $cambios);
    }

    private function obtenerPropuesta(Usuario $usuario, ?array $accion = null): string
    {
        Http::fake(['agente.test/*' => Http::response(['respuesta' => 'Revisa los datos.', 'accion' => $accion ?? $this->propuesta()], 200)]);
        $respuesta = $this->actingAs($usuario, 'web')->postJson('/asistente/chat', ['mensaje' => 'Registra un alumno'])->assertOk();

        return (string) $respuesta->json('accion.id');
    }

    public function test_admin_guarda_la_propuesta_valida_en_sesion(): void
    {
        $admin = $this->usuario('admin');
        $id = $this->obtenerPropuesta($admin);

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $id);
        $this->assertSame('crear_alumnos', session("asistente.acciones.$id.tipo"));
        $this->assertSame('12345678', session("asistente.acciones.$id.datos.0.dni"));
    }

    public function test_estudiante_no_recibe_ni_guarda_la_propuesta(): void
    {
        $this->obtenerPropuesta($this->usuario('estudiante'));

        $this->assertFalse(session()->has('asistente.acciones'));
        $this->assertArrayNotHasKey('accion', session()->all());
    }

    public function test_ignora_accion_invalida_o_tipo_desconocido(): void
    {
        $admin = $this->usuario('admin');
        foreach ([
            $this->propuesta(['datos' => [0 => ['dni' => '1234567']]]),
            $this->propuesta(['tipo' => 'otra_accion']),
        ] as $accion) {
            Http::fake(['agente.test/*' => Http::response(['respuesta' => 'Respuesta.', 'accion' => $accion], 200)]);
            $this->actingAs($admin, 'web')->postJson('/asistente/chat', ['mensaje' => 'Registra un alumno'])
                ->assertOk()->assertJsonMissingPath('accion');
            $this->assertFalse(session()->has('asistente.acciones'));
        }
    }

    public function test_confirmar_crea_alumno_con_credenciales_y_consumo_de_un_solo_uso(): void
    {
        $id = $this->obtenerPropuesta($this->usuario('admin'));
        $respuesta = $this->postJson(route('admin.asistente.accion.confirmar', $id))->assertOk();
        $respuesta->assertJsonPath('usuarios.0', 'Juan_Perez')->assertJsonMissing(['12345678']);
        $this->assertStringNotContainsString('12345678', $respuesta->getContent());
        $alumno = Usuario::where('usuario', 'Juan_Perez')->firstOrFail();
        $this->assertSame('estudiante', $alumno->rol);
        $this->assertTrue($alumno->activo);
        $this->assertSame($this->seccion->id, $alumno->seccion_id);
        $this->assertTrue(Hash::check('12345678', $alumno->password));
        $this->postJson(route('admin.asistente.accion.confirmar', $id))->assertUnprocessable();
    }

    public function test_seccion_desactivada_antes_de_confirmar_no_crea_alumno(): void
    {
        $id = $this->obtenerPropuesta($this->usuario('admin'));
        $this->seccion->update(['activo' => false]);

        $this->postJson(route('admin.asistente.accion.confirmar', $id))->assertUnprocessable();
        $this->assertDatabaseMissing('usuarios', ['nombres' => 'Juan', 'apellidos' => 'Pérez']);
    }

    public function test_rechaza_alumno_duplicado(): void
    {
        Usuario::create([
            'nombres' => 'Juan', 'apellidos' => 'Pérez', 'usuario' => 'Juan_Perez', 'password' => 'password',
            'rol' => 'estudiante', 'activo' => true, 'seccion_id' => $this->seccion->id,
        ]);
        $id = $this->obtenerPropuesta($this->usuario('admin'));

        $this->postJson(route('admin.asistente.accion.confirmar', $id))->assertUnprocessable();
        $this->assertDatabaseCount('usuarios', 2);
    }

    public function test_rechaza_propuesta_vencida(): void
    {
        $id = $this->obtenerPropuesta($this->usuario('admin'));
        $this->travel(11)->minutes();

        $this->postJson(route('admin.asistente.accion.confirmar', $id))->assertUnprocessable();
    }

    public function test_cancelar_consumo_impide_confirmar(): void
    {
        $id = $this->obtenerPropuesta($this->usuario('admin'));

        $this->postJson(route('admin.asistente.accion.cancelar', $id))->assertOk()->assertJson(['mensaje' => 'Registro cancelado.']);
        $this->postJson(route('admin.asistente.accion.confirmar', $id))->assertUnprocessable();
    }

    public function test_solo_admin_puede_confirmar_y_sin_sesion_redirige_al_login(): void
    {
        $id = '00000000-0000-0000-0000-000000000001';
        foreach (['estudiante', 'docente'] as $rol) {
            $this->actingAs($this->usuario($rol), 'web')
                ->postJson(route('admin.asistente.accion.confirmar', $id))->assertForbidden();
        }
        auth('web')->logout();
        $this->post(route('admin.asistente.accion.confirmar', $id))->assertRedirect(route('login'));
    }

    public function test_nueva_propuesta_reemplaza_la_anterior(): void
    {
        $admin = $this->usuario('admin');
        $anterior = $this->obtenerPropuesta($admin);
        $nueva = $this->obtenerPropuesta($admin);

        $this->assertNotSame($anterior, $nueva);
        $this->postJson(route('admin.asistente.accion.confirmar', $anterior))->assertUnprocessable();
        $this->postJson(route('admin.asistente.accion.confirmar', $nueva))->assertOk();
    }

    public function test_admin_confirma_tres_alumnos_en_un_lote_y_no_expone_dnis(): void
    {
        $seccionB = Seccion::create(['nombre' => 'B', 'grado' => '5to', 'activo' => true]);
        $accion = $this->propuesta(['datos' => [
            ['dni' => '12345678', 'apellidos' => 'Pérez', 'nombres' => 'Juan', 'grado' => '5to', 'seccion' => 'A'],
            ['dni' => '12345679', 'apellidos' => 'Ruiz', 'nombres' => 'Ana', 'grado' => '5to', 'seccion' => 'B'],
            ['dni' => '12345680', 'apellidos' => 'Soto', 'nombres' => 'Luis', 'grado' => '5to', 'seccion' => 'A'],
        ]]);
        $id = $this->obtenerPropuesta($this->usuario('admin'), $accion);

        $respuesta = $this->postJson(route('admin.asistente.accion.confirmar', $id))->assertOk();
        $respuesta->assertJsonCount(3, 'usuarios')->assertJsonMissing(['12345678', '12345679', '12345680']);
        foreach (['Juan_Perez', 'Ana_Ruiz', 'Luis_Soto'] as $usuario) {
            $this->assertDatabaseHas('usuarios', ['usuario' => $usuario, 'rol' => 'estudiante']);
        }
        $this->assertSame($seccionB->id, Usuario::where('usuario', 'Ana_Ruiz')->value('seccion_id'));
    }

    public function test_propuesta_con_ocho_alumnos_no_se_guarda(): void
    {
        $datos = array_fill(0, 8, ['dni' => '12345678', 'apellidos' => 'Pérez', 'nombres' => 'Juan', 'grado' => '5to', 'seccion' => 'A']);
        $accion = $this->propuesta(['datos' => $datos]);
        Http::fake(['agente.test/*' => Http::response(['respuesta' => 'Máximo 7.', 'accion' => $accion], 200)]);

        $this->actingAs($this->usuario('admin'), 'web')->postJson('/asistente/chat', ['mensaje' => 'Registra alumnos'])
            ->assertOk()->assertJsonMissingPath('accion');
        $this->assertFalse(session()->has('asistente.acciones'));
    }

    public function test_lote_con_nombres_repetidos_falla_sin_crear_usuarios(): void
    {
        $accion = $this->propuesta(['datos' => [
            ['dni' => '12345678', 'apellidos' => 'Pérez', 'nombres' => 'Juan', 'grado' => '5to', 'seccion' => 'A'],
            ['dni' => '12345679', 'apellidos' => 'Pérez', 'nombres' => 'Juan', 'grado' => '5to', 'seccion' => 'A'],
        ]]);
        $id = $this->obtenerPropuesta($this->usuario('admin'), $accion);

        $this->postJson(route('admin.asistente.accion.confirmar', $id))->assertUnprocessable()
            ->assertJsonPath('mensaje', fn (string $mensaje) => str_contains($mensaje, 'Alumno 2:'));
        $this->assertDatabaseCount('usuarios', 1);
    }

    public function test_lote_con_seccion_desactivada_falla_sin_crear_ningun_alumno(): void
    {
        $seccionB = Seccion::create(['nombre' => 'B', 'grado' => '5to', 'activo' => true]);
        $accion = $this->propuesta(['datos' => [
            ['dni' => '12345678', 'apellidos' => 'Pérez', 'nombres' => 'Juan', 'grado' => '5to', 'seccion' => 'A'],
            ['dni' => '12345679', 'apellidos' => 'Ruiz', 'nombres' => 'Ana', 'grado' => '5to', 'seccion' => 'B'],
        ]]);
        $id = $this->obtenerPropuesta($this->usuario('admin'), $accion);
        $seccionB->update(['activo' => false]);

        $this->postJson(route('admin.asistente.accion.confirmar', $id))->assertUnprocessable();
        $this->assertDatabaseCount('usuarios', 1);
    }

    public function test_limite_de_mensaje_es_1000_para_admin_y_500_para_estudiante(): void
    {
        Http::fake(['agente.test/*' => Http::response(['respuesta' => 'Respuesta.'], 200)]);
        $this->actingAs($this->usuario('admin'), 'web')->postJson('/asistente/chat', ['mensaje' => str_repeat('a', 800)])->assertOk();
        $this->actingAs($this->usuario('estudiante'), 'web')->postJson('/asistente/chat', ['mensaje' => str_repeat('a', 800)])->assertUnprocessable();
    }
}
