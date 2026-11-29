<?php

namespace App\Services\Dwh;

class DwhStabilityEventDetector
{
    /**
     * Detecta caídas entre simulacros comparables del mismo alumno.
     *
     * @param iterable<object> $intentos Ordenados por alumno y fecha de finalización.
     * @return iterable<array<string, int|float|string>>
     */
    public function detectar(iterable $intentos, int $caidaMinimaPct): iterable
    {
        $anteriores = [];

        foreach ($intentos as $intento) {
            if (
                ($intento->tipo ?? null) !== 'simulacro'
                || (int) ($intento->respuestas_validas ?? 0) < 30
                || $intento->puntaje_total === null
                || $intento->puntaje_correcta === null
                || $intento->puntaje_incorrecta === null
                || $intento->puntaje_blanco === null
            ) {
                continue;
            }

            $escala = implode('|', [
                (int) $intento->total_preguntas,
                number_format((float) $intento->puntaje_correcta, 3, '.', ''),
                number_format((float) $intento->puntaje_incorrecta, 3, '.', ''),
                number_format((float) $intento->puntaje_blanco, 3, '.', ''),
            ]);
            $clave = (int) $intento->usuario_id.'|'.$escala;
            $anterior = $anteriores[$clave] ?? null;
            $puntajeActual = (float) $intento->puntaje_total;

            if ($anterior !== null && $anterior['puntaje'] > 0) {
                $limite = $anterior['puntaje'] * (1 - ($caidaMinimaPct / 100));

                if ($puntajeActual <= $limite) {
                    $variacion = (($puntajeActual - $anterior['puntaje']) / abs($anterior['puntaje'])) * 100;

                    yield [
                        'alumno_id' => (int) $intento->alumno_id,
                        'intento_origen_id' => (int) $intento->intento_origen_id,
                        'puntaje_anterior' => $anterior['puntaje'],
                        'puntaje_actual' => $puntajeActual,
                        'variacion_porcentual' => round($variacion, 3),
                        'semaforo' => 'rojo',
                    ];
                }
            }

            // Incluso un puntaje cero o negativo pasa a ser el intento previo;
            // no se salta para comparar contra un intento más antiguo.
            $anteriores[$clave] = ['puntaje' => $puntajeActual];
        }
    }
}
