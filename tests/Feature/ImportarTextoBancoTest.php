<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportarTextoBancoTest extends TestCase
{
    use RefreshDatabase;

    private string $csv;
    private int $preguntaId;

    protected function setUp(): void
    {
        parent::setUp();
        $areaId = DB::table('areas')->insertGetId([
            'nombre' => 'Matemática', 'bloque' => 'conocimientos', 'activo' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $temaId = DB::table('temas')->insertGetId([
            'area_id' => $areaId, 'nombre' => 'Álgebra', 'activo' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->preguntaId = DB::table('preguntas')->insertGetId([
            'codigo' => 'AM_1', 'tema_id' => $temaId, 'enunciado' => 'Enunciado original',
            'nivel' => 'basico', 'solucion' => 'Solución original', 'activo' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->csv = tempnam(sys_get_temp_dir(), 'banco-ocr-');
    }

    protected function tearDown(): void
    {
        @unlink($this->csv);
        parent::tearDown();
    }

    private function escribirCsv(array $filas): void
    {
        $manejador = fopen($this->csv, 'wb');
        fwrite($manejador, "\xEF\xBB\xBF");
        fputcsv($manejador, ['codigo', 'texto', 'confianza', 'tiene_grafico', 'revisar']);
        foreach ($filas as $fila) {
            fputcsv($manejador, $fila);
        }
        fclose($manejador);
    }

    public function test_importa_por_codigo_limpia_texto_y_preserva_enunciado_y_solucion(): void
    {
        $this->escribirCsv([
            ['AM_1', '24, El gráfico muestra una relación.', '90', 'si', 'no'],
            ['AM_X', 'Texto ajeno', '90', 'no', 'no'],
        ]);

        Artisan::call('banco:importar-texto', ['archivo' => $this->csv]);
        $this->assertDatabaseHas('preguntas', [
            'id' => $this->preguntaId, 'texto_extraido' => 'El gráfico muestra una relación.',
            'texto_tiene_grafico' => 1, 'enunciado' => 'Enunciado original', 'solucion' => 'Solución original',
        ]);
        $this->assertStringContainsString('AM_X', Artisan::output());
    }

    public function test_dry_run_no_escribe_y_reporta_codigo_inexistente(): void
    {
        $this->escribirCsv([
            ['AM_1', '24, Texto que no debe guardarse.', '90', 'no', 'no'],
            ['NO_EXISTE', '', '0', 'no', 'si'],
        ]);

        Artisan::call('banco:importar-texto', ['archivo' => $this->csv, '--dry-run' => true]);
        $this->assertDatabaseHas('preguntas', ['id' => $this->preguntaId, 'texto_extraido' => null, 'texto_tiene_grafico' => 0]);
        $this->assertStringContainsString('NO_EXISTE', Artisan::output());
    }
}
