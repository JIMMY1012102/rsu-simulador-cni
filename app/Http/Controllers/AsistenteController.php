<?php

namespace App\Http\Controllers;

use App\Services\Agente\AgentePythonClient;
use Illuminate\Http\Request;

class AsistenteController extends Controller
{
    public function __invoke(Request $request)
    {
        $usuario = $request->user('web');
        abort_unless($usuario && in_array($usuario->rol, ['estudiante', 'admin', 'docente'], true), 403);
        $datos = $request->validate([
            'mensaje' => ['required', 'string', 'min:1', 'max:500'],
        ]);

        try {
            $respuesta = app(AgentePythonClient::class)->responder(
                $datos['mensaje'],
                $usuario->rol,
                (int) $usuario->id,
                $request->session()->getId(),
            );
            return response()->json(['respuesta' => $respuesta]);
        } catch (\Throwable $exception) {
            report($exception);
            return response()->json(['respuesta' => 'El asistente no está disponible en este momento. Intente de nuevo en un minuto.'], 503);
        }
    }
}
