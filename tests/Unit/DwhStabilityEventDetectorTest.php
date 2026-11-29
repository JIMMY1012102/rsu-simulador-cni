<?php

namespace Tests\Unit;

use App\Services\Dwh\DwhStabilityEventDetector;
use PHPUnit\Framework\TestCase;

class DwhStabilityEventDetectorTest extends TestCase
{
    public function test_detecta_caida_del_umbral_entre_simulacros_de_la_misma_escala(): void
    {
        $detector = new DwhStabilityEventDetector();
        $eventos = iterator_to_array($detector->detectar([
            $this->intento(1, 7, 100.0),
            $this->intento(2, 7, 80.0),
        ], 20));

        $this->assertCount(1, $eventos);
        $this->assertSame(2, $eventos[0]['intento_origen_id']);
        $this->assertSame(-20.0, $eventos[0]['variacion_porcentual']);
        $this->assertSame('rojo', $eventos[0]['semaforo']);
    }

    public function test_no_compara_alumnos_ni_escalas_diferentes(): void
    {
        $detector = new DwhStabilityEventDetector();
        $eventos = iterator_to_array($detector->detectar([
            $this->intento(1, 7, 100.0),
            $this->intento(2, 8, 10.0),
            $this->intento(3, 7, 10.0, 50, 10.0),
        ], 20));

        $this->assertCount(0, $eventos);
    }

    public function test_no_usa_un_puntaje_cero_como_base_de_una_caida(): void
    {
        $detector = new DwhStabilityEventDetector();
        $eventos = iterator_to_array($detector->detectar([
            $this->intento(1, 7, 0.0),
            $this->intento(2, 7, -1.125),
        ], 20));

        $this->assertCount(0, $eventos);
    }

    public function test_ignora_intentos_que_no_son_simulacros(): void
    {
        $detector = new DwhStabilityEventDetector();
        $practica = $this->intento(1, 7, 100.0);
        $practica->tipo = 'practica';

        $eventos = iterator_to_array($detector->detectar([
            $practica,
            $this->intento(2, 7, 10.0),
        ], 20));

        $this->assertCount(0, $eventos);
    }

    private function intento(
        int $id,
        int $usuarioId,
        float $puntaje,
        int $totalPreguntas = 100,
        float $puntajeCorrecta = 20.0,
        float $puntajeIncorrecta = -1.125,
        float $puntajeBlanco = 0.0
    ): object {
        return (object) [
            'intento_origen_id' => $id,
            'usuario_id' => $usuarioId,
            'alumno_id' => $usuarioId + 100,
            'tipo' => 'simulacro',
            'total_preguntas' => $totalPreguntas,
            'puntaje_total' => $puntaje,
            'puntaje_correcta' => $puntajeCorrecta,
            'puntaje_incorrecta' => $puntajeIncorrecta,
            'puntaje_blanco' => $puntajeBlanco,
        ];
    }
}
