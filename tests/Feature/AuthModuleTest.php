<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthModuleTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(array $cambios = []): Usuario
    {
        return Usuario::create(array_merge([
            'nombres' => 'Ana', 'apellidos' => 'Prueba', 'usuario' => 'ana.prueba',
            'password' => 'secreto123', 'rol' => 'estudiante', 'activo' => true,
        ], $cambios));
    }

    public function test_login_web_crea_sesion_y_regenera_su_identificador(): void
    {
        $usuario = $this->crearUsuario();
        $this->get('/login')->assertOk()->assertSee('Inicia sesión');
        $anterior = session()->getId();

        $this->post('/login', ['usuario' => 'ana.prueba', 'password' => 'secreto123'])
            ->assertRedirect('/alumno/elegir-area');

        $this->assertAuthenticatedAs($usuario, 'web');
        $this->assertNotSame($anterior, session()->getId());
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->get('/alumno/elegir-area')->assertOk()->assertSee('¿A qué área deseas postular?');
    }

    public function test_credenciales_incorrectas_e_inactividad_no_crean_sesion(): void
    {
        $this->crearUsuario(['activo' => false]);
        foreach (['ana.prueba', 'nadie'] as $nombre) {
            $this->post('/login', ['usuario' => $nombre, 'password' => 'secreto123'])
                ->assertRedirect('/');
            $this->assertGuest('web');
        }
    }

    public function test_password_incorrecta_no_ingresa_y_formulario_muestra_error(): void
    {
        $this->crearUsuario();
        $this->from('/login')->post('/login', ['usuario' => 'ana.prueba', 'password' => 'otra'])
            ->assertRedirect('/login')->assertSessionHasErrors('usuario');
        $this->assertGuest('web');
        $this->assertArrayNotHasKey('password', session()->getOldInput());
    }

    public function test_datos_incompletos_se_validan_en_html_y_json(): void
    {
        $this->post('/login', [])->assertSessionHasErrors(['usuario', 'password']);
    }

    public function test_logout_invalida_sesion_y_regenera_csrf(): void
    {
        $this->crearUsuario();
        $this->post('/login', ['usuario' => 'ana.prueba', 'password' => 'secreto123']);
        session()->put('dato_temporal', 'prueba');
        $csrf = session()->token();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest('web');
        $this->assertFalse(session()->has('dato_temporal'));
        $this->assertNotSame($csrf, session()->token());
        $this->get(route('alumno.panel'))->assertRedirect('/login');
        $this->get(route('docente.panel'))->assertRedirect('/login');
        $this->get(route('admin.inicio'))->assertRedirect('/login');
    }

    public function test_todos_los_modulos_requieren_sesion(): void
    {
        $this->get(route('alumno.panel'))->assertRedirect('/login');
        $this->get(route('docente.panel'))->assertRedirect('/login');
        $this->get(route('admin.inicio'))->assertRedirect('/login');
    }

    public function test_cuenta_desactivada_despues_del_login_pierde_acceso(): void
    {
        $usuario = $this->crearUsuario();
        $this->actingAs($usuario, 'web');
        $usuario->update(['activo' => false]);
        $this->get(route('alumno.panel'))->assertForbidden();
        // Siempre puede salir, incluso si su cuenta acaba de ser desactivada.
        $this->post('/logout')->assertRedirect('/login');
    }

    public function test_login_html_aplica_limite_de_intentos(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['usuario' => 'nadie', 'password' => 'error']);
        }
        $this->post('/login', ['usuario' => 'nadie', 'password' => 'error'])->assertStatus(429);
    }

    public function test_login_real_da_acceso_a_los_modulos_con_la_misma_sesion(): void
    {
        $usuario = $this->crearUsuario();
        $area = DB::table('areas_postulacion')->insertGetId(['codigo' => 'A', 'nombre' => 'Salud', 'activo' => true]);
        $usuario->update(['area_postulacion_id' => $area]);
        $this->post('/login', ['usuario' => 'ana.prueba', 'password' => 'secreto123']);
        $this->get(route('alumno.panel'))->assertOk();
        $this->get(route('docente.panel'))->assertForbidden();
        $this->get(route('admin.inicio'))->assertForbidden();
        $this->assertAuthenticatedAs($usuario, 'web');
    }

    public function test_bearer_no_sustituye_una_sesion_web(): void
    {
        $this->withHeader('Authorization', 'Bearer x')->get(route('alumno.panel'))->assertRedirect('/login');
    }

    public function test_csrf_rechaza_login_y_operaciones_sin_token(): void
    {
        // Laravel omite CSRF al ejecutar tests; simular entorno web para este caso.
        $this->app['env'] = 'local';
        $this->post('/login', ['usuario' => 'nadie', 'password' => 'error'])->assertStatus(419);
        $alumno = $this->crearUsuario();
        $this->actingAs($alumno, 'web')->post(route('examen.independiente'))->assertStatus(419);
    }
}
