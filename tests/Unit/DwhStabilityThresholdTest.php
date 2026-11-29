<?php

namespace Tests\Unit;

use App\Services\Dwh\AnalyticsService;
use PHPUnit\Framework\TestCase;

class DwhStabilityThresholdTest extends TestCase
{
    public function test_clasifica_los_tres_niveles_con_los_limites_configurados(): void
    {
        $analytics = new AnalyticsService();

        $this->assertSame('verde', $analytics->clasificarSemaforo(9.99, 10, 20));
        $this->assertSame('amarillo', $analytics->clasificarSemaforo(10.0, 10, 20));
        $this->assertSame('amarillo', $analytics->clasificarSemaforo(20.0, 10, 20));
        $this->assertSame('rojo', $analytics->clasificarSemaforo(20.01, 10, 20));
    }

    public function test_el_umbral_amarillo_no_puede_ser_menor_que_el_verde(): void
    {
        $analytics = new AnalyticsService();

        $this->assertSame('amarillo', $analytics->clasificarSemaforo(15.0, 20, 10));
        $this->assertSame('rojo', $analytics->clasificarSemaforo(20.01, 20, 10));
    }
}
