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
            'tipo' => 'crear_alumno',
            'datos' => ['dni' => '12345678', 'apellidos' => 'Pérez', 'nombres' => 'Juan', 'grado' => '5to', 'seccion' => 'A'],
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
        $this->assertSame('crear_alumno', session("asistente.acciones.$id.tipo"));
        $this->assertSame('12345678', session("asistente.acciones.$id.datos.dni"));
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
            $this->propuesta(['datos' => ['dni' => '1234567']]),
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
        $respuesta->assertJsonPath('usuario', 'Juan_Perez')->assertJsonMissing(['12345678']);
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
}
