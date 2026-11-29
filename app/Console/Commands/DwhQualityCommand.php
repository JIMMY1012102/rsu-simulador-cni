<?php

namespace App\\Console\\Commands;

use App\\Services\\Dwh\\AnalyticsService;
use Illuminate\\Console\\Command;

class DwhQualityCommand extends Command
{
    protected $signature = 'dwh:calidad {--min-respuestas=20}';
    protected $description = 'Calcula calidad de datos y métricas básicas de preguntas del DWH';

    public function handle(AnalyticsService $analytics): int
    {
        $this->info('Preguntas evaluadas: '.$analytics->calidadPreguntas((int) $this->option('min-respuestas')));
        foreach ($analytics->reporteCalidad() as $row) {
            $this->line($row['tabla'].' · '.$row['regla'].': '.$row['afectados']);
        }
        return self::SUCCESS;
    }
}
