<?php

namespace App\Console\Commands;

use App\Services\Dwh\AnalyticsService;
use Illuminate\Console\Command;

class DwhQualityCommand extends Command
{
    protected $signature = 'dwh:calidad {--min-respuestas=20}';
    protected $description = 'Calcula calidad de datos y métricas básicas de preguntas del DWH';

    public function handle(AnalyticsService $analytics): int
    {
        $minimo = max(1, (int) $this->option('min-respuestas'));
        $evaluadas = $analytics->calidadPreguntas($minimo);
        $this->info("Preguntas evaluadas: {$evaluadas} (mínimo de respuestas válidas por pregunta: {$minimo})");
        if ($evaluadas === 0) {
            $this->warn('No hay preguntas con suficiente muestra para estimar dificultad. No se generan indicadores con muestras insuficientes.');
        }
        foreach ($analytics->reporteCalidad() as $row) {
            $this->line($row['tabla'].' · '.$row['regla'].': '.$row['afectados']);
        }
        return self::SUCCESS;
    }
}
