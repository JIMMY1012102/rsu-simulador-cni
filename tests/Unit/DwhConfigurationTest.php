<?php

namespace Tests\\Unit;

use App\\Services\\Dwh\\DwhConfiguration;
use Illuminate\\Support\\Facades\\DB;
use Mockery;
use Tests\\TestCase;

class DwhConfigurationTest extends TestCase
{
    public function test_it_preserves_an_explicit_zero_configuration_value(): void
    {
        $query = Mockery::mock();
        $query->shouldReceive('where')->once()->with('clave', 'estabilidad_cv_verde')->andReturnSelf();
        $query->shouldReceive('value')->once()->with('valor')->andReturn('0');

        DB::shouldReceive('table')->once()->with('dwh_configuracion')->andReturn($query);

        $this->assertSame(0, app(DwhConfiguration::class)->get('estabilidad_cv_verde'));
    }

    public function test_it_uses_the_default_when_configuration_is_missing(): void
    {
        $query = Mockery::mock();
        $query->shouldReceive('where')->once()->with('clave', 'estabilidad_cv_verde')->andReturnSelf();
        $query->shouldReceive('value')->once()->with('valor')->andReturn(null);

        DB::shouldReceive('table')->once()->with('dwh_configuracion')->andReturn($query);

        $this->assertSame(10, app(DwhConfiguration::class)->get('estabilidad_cv_verde'));
    }

    public function test_unknown_configuration_keys_default_to_zero(): void
    {
        $query = Mockery::mock();
        $query->shouldReceive('where')->once()->with('clave', 'clave_desconocida')->andReturnSelf();
        $query->shouldReceive('value')->once()->with('valor')->andReturn(null);

        DB::shouldReceive('table')->once()->with('dwh_configuracion')->andReturn($query);

        $this->assertSame(0, app(DwhConfiguration::class)->get('clave_desconocida'));
    }
}
