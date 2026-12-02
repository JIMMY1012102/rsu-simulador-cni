<?php

namespace App\Services\Agente;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AgentePythonClient
{
    public function responder(string $mensaje, string $rol, int $usuarioId, string $sesion): string
    {
        $token = (string) config('asistente.token');
        $url = (string) config('asistente.url');

        if ($token === '' || $url === '' || $usuarioId < 1 || $sesion === '') {
            throw new RuntimeException('El servicio del asistente no está disponible.');
        }

        try {
            $respuesta = Http::acceptJson()
                ->withHeader('X-Agente-Token', $token)
                ->timeout((int) config('asistente.timeout', 60))
                ->post($url, [
                    'sesion' => $sesion,
                    'mensaje' => $mensaje,
                    'rol' => $rol,
                    'usuario_id' => $usuarioId,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('El servicio del asistente no está disponible.', previous: $exception);
        }

        if (!$respuesta->successful() || !is_string($respuesta->json('respuesta'))) {
            throw new RuntimeException('El servicio del asistente no está disponible.');
        }

        return $respuesta->json('respuesta');
    }
}
