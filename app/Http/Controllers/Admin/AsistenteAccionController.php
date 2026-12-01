<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\RegistroAlumnosService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/** Consume una propuesta de sesión una sola vez y vuelve a validar todos los datos antes de crear al alumno. */
class AsistenteAccionController extends Controller
{
    public function confirmar(Request $request, string $accion, RegistroAlumnosService $registro): JsonResponse
    {
        $pendiente = $request->session()->pull("asistente.acciones.$accion");
        if (! $pendiente || ($pendiente['vence'] ?? 0) < now()->timestamp) {
            return response()->json(['mensaje' => 'La propuesta venció o ya se usó. Pídela de nuevo al asistente.'], 422);
        }

        try {
            $filas = $registro->preparar([['fila' => 1] + $pendiente['datos']]);
            $registro->registrar($filas);
        } catch (ValidationException $e) {
            $mensajes = array_map(
                fn (string $mensaje) => preg_replace('/^Fila 1: /', '', $mensaje),
                Arr::flatten($e->errors()),
            );

            return response()->json(['mensaje' => implode(' ', $mensajes)], 422);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['mensaje' => 'No se registró al alumno. Inténtalo de nuevo.'], 422);
        }

        $alumno = $filas[0];

        return response()->json([
            'mensaje' => "Alumno registrado: {$alumno['nombres']} {$alumno['apellidos']}. Usuario: {$alumno['usuario']}. Contraseña inicial: su DNI.",
            'usuario' => $alumno['usuario'],
        ]);
    }

    public function cancelar(Request $request, string $accion): JsonResponse
    {
        $request->session()->forget("asistente.acciones.$accion");

        return response()->json(['mensaje' => 'Registro cancelado.']);
    }
}
