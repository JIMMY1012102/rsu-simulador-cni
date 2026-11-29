<?php

namespace Tests\\Feature;

use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Route;
use Tests\\TestCase;

class DwhAnalyticsRouteConstraintTest extends TestCase
{
    public function test_olap_route_accepts_only_the_five_supported_operations(): void
    {
        $route = Route::getRoutes()->getByName('dwh.olap');

        $this->assertNotNull($route);

        foreach (['drill-down', 'roll-up', 'slice', 'dice', 'pivot'] as $operation) {
            $request = Request::create('/analitica/olap/'.$operation, 'GET');
            $this->assertTrue($route->matches($request), "Expected {$operation} to match the OLAP route.");
        }

        foreach (['delete', 'truncate', 'unknown', 'admin'] as $operation) {
            $request = Request::create('/analitica/olap/'.$operation, 'GET');
            $this->assertFalse($route->matches($request), "Unexpected operation {$operation} matched the OLAP route.");
        }
    }
}
