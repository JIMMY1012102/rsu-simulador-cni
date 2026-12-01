<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Support\Facades\Route;

class IntentosModuleTest extends TestCase
{
    public function test_el_contrato_json_existe(): void
    {
        $ruta = base_path('contracts/intentos.json');

        $this->assertFileExists($ruta);

        $contrato = json_decode(file_get_contents($ruta), true);

        $this->assertIsArray($contrato);
        $this->assertSame('intentos', $contrato['module']);
        $this->assertCount(4, $contrato['endpoints']);
    }
}
