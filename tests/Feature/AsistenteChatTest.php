<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AsistenteChatTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol): Usuario
    {
        return Usuario::create([
            'nombres' => 'Usuario', 'apellidos' => 'Prueba',
            'usuario' => $rol.'_'.uniqid(), 'password' => 'password',
            'rol' => $rol, 'activo' => true,
        ]);
    }

    public function test_sin_sesion_no_puede_entrar(): void
    {
        $this->postJson('/asistente/chat', ['mensaje' => 'Hola'])->assertUnauthorized();
    }

    public function test_estudiante_envia_rol_e_id_de_sesion(): void
    {
        config(['asistente.enabled' => true, 'asistente.url' => 'http://agente.test/chat', 'asistente.token' => 'secreto']);
        Http::fake(['agente.test/*' => Http::response(['respuesta' => 'Resultados'], 200)]);
        $usuario = $this->usuario('estudiante');
        $this->actingAs($usuario, 'web')->postJson('/asistente/chat', ['mensaje' => 'Mis resultados'])->assertOk();
        Http::assertSent(fn ($r) => $r['rol'] === 'estudiante' && (int) $r['usuario_id'] === $usuario->id && is_string($r['sesion']) && $r['sesion'] !== '' && $r->hasHeader('X-Agente-Token', 'secreto'));
    }

    public function test_admin_envia_rol_e_id_correctos(): void
    {
        config(['asistente.enabled' => true, 'asistente.url' => 'http://agente.test/chat', 'asistente.token' => 'secreto']);
        Http::fake(['agente.test/*' => Http::response(['respuesta' => 'Resumen'], 200)]);
        $usuario = $this->usuario('admin');
        $this->actingAs($usuario, 'web')->postJson('/asistente/chat', ['mensaje' => 'Resumen'])->assertOk();
        Http::assertSent(fn ($r) => $r['rol'] === 'admin' && (int) $r['usuario_id'] === $usuario->id);
    }

    public function test_chat_docente_no_usa_la_ruta_compartida_de_admin_y_estudiante(): void
    {
        config(['asistente.url' => 'http://agente.test/chat', 'asistente.token' => 'secreto']);
        Http::fake(['agente.test/*' => Http::response(['respuesta' => 'Resumen de sección'], 200)]);
        $usuario = $this->usuario('docente');
        $this->actingAs($usuario, 'web')->postJson('/asistente/chat', [
            'mensaje' => 'Resumen', 'usuario_id' => 999, 'rol' => 'admin', 'sesion' => 'otra',
        ])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_panel_docente_no_renderiza_el_menu_global_transitorio(): void
    {
        $this->actingAs($this->usuario('docente'), 'web')
            ->get('/docente')
            ->assertOk()
            ->assertDontSee('class="brand"', false);
    }

    public function test_mensaje_vacio_o_mayor_a_500_caracteres_se_rechaza(): void
    {
        $usuario = $this->usuario('estudiante');
        $this->actingAs($usuario, 'web')->postJson('/asistente/chat', ['mensaje' => ''])->assertUnprocessable();
        $this->actingAs($usuario, 'web')->postJson('/asistente/chat', ['mensaje' => str_repeat('x', 501)])->assertUnprocessable();
    }

    public function test_agente_caido_devuelve_mensaje_amable(): void
    {
        config(['asistente.enabled' => true, 'asistente.url' => 'http://agente.test/chat', 'asistente.token' => 'secreto']);
        Http::fake(['agente.test/*' => Http::response([], 500)]);
        $this->actingAs($this->usuario('estudiante'), 'web')->postJson('/asistente/chat', ['mensaje' => 'Hola'])
            ->assertStatus(503)->assertJson(['respuesta' => 'El asistente no está disponible en este momento. Intente de nuevo en un minuto.']);
    }

    public function test_agente_desactivado_devuelve_mensaje_claro(): void
    {
        config(['asistente.enabled' => false]);

        $this->actingAs($this->usuario('estudiante'), 'web')
            ->postJson('/asistente/chat', ['mensaje' => 'Hola'])
            ->assertStatus(503)
            ->assertJson(['respuesta' => 'El asistente está desactivado en este momento. Inténtelo nuevamente más tarde.']);
    }

    public function test_chat_incluye_botones_de_voz_y_el_microfono_respeta_el_estado_del_asistente(): void
    {
        $this->seed(\Database\Seeders\AreaPostulacionSeeder::class);
        $alumno = $this->usuario('estudiante');
        $alumno->area_postulacion_id = \Illuminate\Support\Facades\DB::table('areas_postulacion')
            ->where('codigo', 'A')->value('id');
        $alumno->save();

        config(['asistente.enabled' => true]);
        $this->actingAs($alumno, 'web')->get(route('alumno.panel'))
            ->assertSee('data-microfono', false)
            ->assertSee('Dictar por voz')
            ->assertSee('cni-asistente__enviar', false);

        config(['asistente.enabled' => false]);
        $this->actingAs($alumno, 'web')->get(route('alumno.panel'))
            ->assertSee('data-microfono hidden aria-pressed="false" aria-label="Dictar por voz" title="Dictar por voz" disabled', false);
    }

    public function test_chat_sigue_visible_cuando_el_agente_esta_desactivado(): void
    {
        config(['asistente.enabled' => false]);
        // El alumno necesita área asignada para llegar al panel: RedirigirPanelEstudiante
        // redirige /panel → alumno.panel, y sin área ese panel vuelve a elegir-area.
        // Se usa área 'A' que siempre está en config/panel_alumno.php.
        $this->seed(\Database\Seeders\AreaPostulacionSeeder::class);
        $alumno = $this->usuario('estudiante');
        $alumno->area_postulacion_id = \Illuminate\Support\Facades\DB::table('areas_postulacion')
            ->where('codigo', 'A')->value('id');
        $alumno->save();

        $this->actingAs($alumno, 'web')
            ->get(route('alumno.panel'))
            ->assertSee('Servicio desactivado')
            ->assertSee('El asistente está desactivado en este momento.');
    }


    public function test_chat_muestra_preguntas_sugeridas_segun_el_rol(): void
    {
        $this->seed(\Database\Seeders\AreaPostulacionSeeder::class);
        $alumno = $this->usuario('estudiante');
        $alumno->area_postulacion_id = \Illuminate\Support\Facades\DB::table('areas_postulacion')
            ->where('codigo', 'A')->value('id');
        $alumno->save();

        config(['asistente.enabled' => true]);
        $this->actingAs($alumno, 'web')->get(route('alumno.panel'))
            ->assertSee('class="cni-asistente__sugerencias"', false)
            ->assertSee('¿Qué preguntas fallé en mi último examen?')
            ->assertSee('Ármame un plan de estudio para esta semana')
            ->assertDontSee('Quiero registrar alumnos');

        config(['cni.administracion_academica_enabled' => true]);
        $this->actingAs($this->usuario('admin'), 'web')->get(route('admin.subtemas.index'))
            ->assertOk()
            ->assertSee('Quiero registrar alumnos')
            ->assertSee('¿Qué alumnos están en riesgo?')
            ->assertDontSee('Ármame un plan de estudio para esta semana');

        config(['asistente.enabled' => false]);
        $this->actingAs($alumno, 'web')->get(route('alumno.panel'))
            ->assertDontSee('class="cni-asistente__sugerencias"', false);
    }

}
