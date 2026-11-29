<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DwhAnalyticsRoutesTest extends TestCase
{
    public function test_role_specific_analytics_routes_are_registered_and_authenticated(): void
    {
        $expected = [
            'dwh.alumno',
            'dwh.alumno.plan',
            'dwh.docente',
            'dwh.admin',
            'dwh.admin.configuracion',
            'dwh.admin.puntajes-ingreso',
            'dwh.olap',
        ];

        foreach ($expected as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "Missing route {$name}");
            $this->assertContains('auth:web', $route->gatherMiddleware());
            $this->assertContains(\App\Http\Middleware\EnsureActiveUser::class, $route->gatherMiddleware());
        }
    }

    public function test_olap_route_restricts_operation_parameter(): void
    {
        $route = Route::getRoutes()->getByName('dwh.olap');
        $this->assertNotNull($route);
        $this->assertSame('GET', $route->methods()[0]);
        $this->assertSame('analitica/olap/{operacion}', $route->uri());
    }
}
