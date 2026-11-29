<?php

namespace App\\Services\\Dwh;

/**
 * Clasifica un puntaje del simulador frente al rango histórico de admisión.
 * La comparación solo es válida cuando el intento usa la escala oficial configurada.
 */
class AdmissionScoreComparator
{
    public const TOTAL_PREGUNTAS = 100;
    public const PUNTAJE_CORRECTA = 20.000;
    public const PUNTAJE_INCORRECTA = -1.125;
    public const PUNTAJE_BLANCO = 0.000;

    /**
     * @return array{estado:string,brecha:?float,exceso:?float}
     */
    public function comparar(?float $puntaje, ?float $minimo, ?float $maximo): array
    {
        if ($puntaje === null) {
            return ['estado' => 'sin_puntaje', 'brecha' => null, 'exceso' => null];
        }

        if ($minimo === null || $maximo === null || $minimo > $maximo) {
            return ['estado' => 'rango_incompleto', 'brecha' => null, 'exceso' => null];
        }

        if ($puntaje < $minimo) {
            return [
                'estado' => 'por_debajo',
                'brecha' => round($minimo - $puntaje, 3),
                'exceso' => null,
            ];
        }

        if ($puntaje <= $maximo) {
            return ['estado' => 'dentro_rango', 'brecha' => 0.0, 'exceso' => null];
        }

        return [
            'estado' => 'por_encima',
            'brecha' => null,
            'exceso' => round($puntaje - $maximo, 3),
        ];
    }
}
