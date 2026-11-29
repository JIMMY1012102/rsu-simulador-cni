<?php

namespace Tests\Unit;

use App\Services\Dwh\AdmissionScoreComparator;
use PHPUnit\Framework\TestCase;

class AdmissionScoreComparatorTest extends TestCase
{
    private AdmissionScoreComparator $comparador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->comparador = new AdmissionScoreComparator();
    }

    public function test_la_escala_de_referencia_corresponde_a_100_preguntas_y_puntajes_configurados(): void
    {
        $this->assertSame(100, AdmissionScoreComparator::TOTAL_PREGUNTAS);
        $this->assertSame(20.0, AdmissionScoreComparator::PUNTAJE_CORRECTA);
        $this->assertSame(-1.125, AdmissionScoreComparator::PUNTAJE_INCORRECTA);
        $this->assertSame(0.0, AdmissionScoreComparator::PUNTAJE_BLANCO);
    }

    public function test_puntaje_menor_al_minimo_queda_por_debajo(): void
    {
        $resultado = $this->comparador->comparar(1190.0, 1200.0, 1650.0);

        $this->assertSame('por_debajo', $resultado['estado']);
        $this->assertSame(10.0, $resultado['brecha']);
        $this->assertNull($resultado['exceso']);
    }

    public function test_los_extremos_del_rango_se_consideran_dentro(): void
    {
        $minimo = $this->comparador->comparar(1200.0, 1200.0, 1650.0);
        $maximo = $this->comparador->comparar(1650.0, 1200.0, 1650.0);

        $this->assertSame('dentro_rango', $minimo['estado']);
        $this->assertSame('dentro_rango', $maximo['estado']);
    }

    public function test_puntaje_mayor_al_maximo_supera_el_rango(): void
    {
        $resultado = $this->comparador->comparar(1700.0, 1200.0, 1650.0);

        $this->assertSame('por_encima', $resultado['estado']);
        $this->assertSame(50.0, $resultado['exceso']);
        $this->assertNull($resultado['brecha']);
    }

    public function test_no_clasifica_si_falta_puntaje_o_un_extremo_del_rango(): void
    {
        $sinPuntaje = $this->comparador->comparar(null, 1200.0, 1650.0);
        $sinMaximo = $this->comparador->comparar(1400.0, 1200.0, null);

        $this->assertSame('sin_puntaje', $sinPuntaje['estado']);
        $this->assertSame('rango_incompleto', $sinMaximo['estado']);
    }
}
