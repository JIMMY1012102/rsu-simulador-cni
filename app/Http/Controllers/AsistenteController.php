<?php

namespace App\Http\Controllers;

use App\Services\Agente\AgentePythonClient;
use Illuminate\Http\Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AsistenteController extends Controller
{
    public function __invoke(Request $request)
    {
        $usuario = $request->user('web');
        abort_unless($usuario && in_array($usuario->rol, ['estudiante', 'admin'], true), 403);

        $datos = $request->validate([
            // El admin puede pegar hasta 7 alumnos; el estudiante mantiene 500.
            'mensaje' => ['required', 'string', 'min:1', 'max:'.($usuario->rol === 'admin' ? 1000 : 500)],
            'sesion' => ['nullable', 'string', 'max:120'],
        ]);

        if (! config('asistente.enabled')) {
            return response()->json([
                'respuesta' => 'El asistente está desactivado en este momento. Inténtelo nuevamente más tarde.',
            ], 503);
        }

        try {
            $respuesta = Http::acceptJson()
                ->withHeader('X-Agente-Token', (string) config('asistente.token'))
                ->timeout((int) config('asistente.timeout', 60))
                ->post(config('asistente.url'), [
                    'sesion' => $request->session()->getId(),
                    'mensaje' => $datos['mensaje'],
                    'rol' => $usuario->rol,
                    'usuario_id' => (int) $usuario->id,
                ]);
            if (! $respuesta->successful()) {
                return response()->json(['respuesta' => 'El asistente no está disponible en este momento. Intente de nuevo en un minuto.'], 503);
            }
            $cuerpo = ['respuesta' => (string) $respuesta->json('respuesta', 'No pude generar una respuesta.')];
            $accion = $this->guardarAccionPendiente($request, $respuesta->json('accion'));
            if ($accion !== null) {
                $cuerpo['accion'] = $accion;
            }

            return response()->json($cuerpo);
        } catch (ConnectionException $exception) {
            report($exception);

            return response()->json(['respuesta' => 'El asistente no está disponible en este momento. Intente de nuevo en un minuto.'], 503);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['respuesta' => 'El asistente no está disponible en este momento. Intente de nuevo en un minuto.'], 503);
        }
    }

    /** La propuesta del agente no se ejecuta: se valida su forma, se guarda en la sesión del administrador para un solo uso y se confirma en otra petición. */
    private function guardarAccionPendiente(Request $request, mixed $accion): ?array
    {
        if ($request->user('web')?->rol !== 'admin' || ! is_array($accion)) {
            return null;
        }
        $validacion = Validator::make($accion, [
            'tipo' => ['required', 'in:crear_alumnos'],
            'datos' => ['required', 'array', 'min:1', 'max:7'],
            'datos.*' => ['required', 'array'],
            'datos.*.dni' => ['required', 'string', 'regex:/^[0-9]{8}$/D'],
            'datos.*.apellidos' => ['required', 'string', 'max:100'],
            'datos.*.nombres' => ['required', 'string', 'max:100'],
            'datos.*.grado' => ['required', 'string', 'max:20'],
            'datos.*.seccion' => ['required', 'string', 'max:10'],
        ]);
        if ($validacion->fails()) {
            return null;
        }

        $id = (string) Str::uuid();
        $datos = array_map(fn (array $alumno) => Arr::only($alumno, ['dni', 'apellidos', 'nombres', 'grado', 'seccion']), array_values($accion['datos']));
        $request->session()->forget('asistente.acciones');
        $request->session()->put("asistente.acciones.$id", [
            'tipo' => 'crear_alumnos',
            'datos' => $datos,
            'vence' => now()->addMinutes(10)->timestamp,
        ]);

        return ['id' => $id, 'tipo' => 'crear_alumnos', 'datos' => $datos];
    }
}
