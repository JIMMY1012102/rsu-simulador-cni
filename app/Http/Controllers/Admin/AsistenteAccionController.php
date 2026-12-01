<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\RegistroAlumnosService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/** Consume una propuesta de sesión una sola vez y vuelve a validar todos los datos antes de crear a los alumnos (todos o ninguno). */
class AsistenteAccionController extends Controller
{
    public function confirmar(Request $request, string $accion, RegistroAlumnosService $registro): JsonResponse
    {
        $pendiente = $request->session()->pull("asistente.acciones.$accion");
        if (! $pendiente || ($pendiente['vence'] ?? 0) < now()->timestamp) {
            return response()->json(['mensaje' => 'La propuesta venció o ya se usó. Pídela de nuevo al asistente.'], 422);
        }

        try {
            // Cada alumno conserva su número para que el error diga a cuál corresponde.
            $filas = $registro->preparar(array_map(
                fn (array $alumno, int $indice) => ['fila' => $indice + 1] + $alumno,
                $pendiente['datos'],
                array_keys($pendiente['datos']),
            ));
            $registro->registrar($filas);
        } catch (ValidationException $e) {
            $mensajes = array_map(
                fn (string $mensaje) => preg_replace('/^Fila (\d+): /', 'Alumno $1: ', $mensaje),
                Arr::flatten($e->errors()),
            );

            return response()->json(['mensaje' => implode(' ', $mensajes)], 422);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['mensaje' => 'No se registró ningún alumno. Inténtalo de nuevo.'], 422);
        }

        $usuarios = array_column($filas, 'usuario');
        $mensaje = count($filas) === 1
            ? "Alumno registrado: {$filas[0]['nombres']} {$filas[0]['apellidos']}. Usuario: {$usuarios[0]}. Contraseña inicial: su DNI."
            : 'Se registraron '.count($filas).' alumnos. Usuarios: '.implode(', ', $usuarios).'. Contraseña inicial de cada uno: su DNI.';

        return response()->json(['mensaje' => $mensaje, 'usuarios' => $usuarios]);
    }

    public function cancelar(Request $request, string $accion): JsonResponse
    {
        $request->session()->forget("asistente.acciones.$accion");

        return response()->json(['mensaje' => 'Registro cancelado.']);
    }
}
