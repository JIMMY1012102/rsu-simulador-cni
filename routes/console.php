<?php

use App\Services\IntentoService;
use App\Services\Dwh\EtlService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Validation\ValidationException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cierre síncrono: utiliza la misma finalización y calificación que el envío manual.
Artisan::command('intentos:cerrar-vencidos', function (IntentoService $servicio) {
    $fallos = 0;
    $cerrados = 0;
    DB::table('intentos')->where('estado', 'en_curso')
        ->whereNotNull('fecha_limite')->where('fecha_limite', '<=', now())
        ->select(['id', 'usuario_id'])->chunkById(100, function ($intentos) use ($servicio, &$fallos, &$cerrados) {
            foreach ($intentos as $intento) {
                try {
                    $servicio->finalizar((int) $intento->id, (int) $intento->usuario_id);
                    $cerrados++;
                } catch (ValidationException $e) {
                    $this->error('No se pudo cerrar el intento '.$intento->id.': '.$e->getMessage());
                    $fallos++;
                }
            }
        });
    $this->info("Intentos cerrados: {$cerrados}. Fallos: {$fallos}.");

    return $fallos > 0 ? 1 : 0;
})->purpose('Finaliza y califica los intentos cuyo tiempo terminó');

Schedule::command('intentos:cerrar-vencidos')->everyMinute()->withoutOverlapping();

Artisan::command('dwh:etl', function (EtlService $etl) {
    $resultado = $etl->ejecutar();
    $this->info('ETL completado. Corrida '.$resultado['run_id'].': '.$resultado['cargados'].' cargados, '.$resultado['duplicados'].' duplicados, '.$resultado['rechazados'].' rechazados.');
})->purpose('Ejecuta la carga incremental e idempotente del Data Warehouse CNI');

Schedule::command('dwh:etl')->hourly()->withoutOverlapping();


Artisan::command('dwh:calidad {--min-respuestas=}', function (\App\Services\Dwh\AnalyticsService $analytics) {
    $opcion = $this->option('min-respuestas');
    $minimo = $opcion !== null
        ? max(1, (int) $opcion)
        : app(\App\Services\Dwh\DwhConfiguration::class)->get('calidad_min_respuestas');
    $evaluadas = $analytics->calidadPreguntas($minimo);
    $this->info("Preguntas evaluadas: {$evaluadas} (mínimo de respuestas válidas por pregunta: {$minimo})");
    if ($evaluadas === 0) {
        $this->warn('No hay preguntas con suficiente muestra para estimar dificultad. No se generan indicadores con muestras insuficientes.');
    }
    foreach ($analytics->reporteCalidad() as $row) {
        $this->line($row['tabla'].' · '.$row['regla'].': '.$row['afectados']);
    }
    $this->info('Reporte de calidad registrado.');
})->purpose('Calcula índices descriptivos de preguntas y valida calidad del DWH');

Schedule::command('dwh:calidad')->hourlyAt(15)->withoutOverlapping();

Artisan::command('dwh:similitudes', function (\App\Services\Dwh\AnalyticsService $analytics) {
    $total = $analytics->detectarSimilitudes();
    $this->info("Alertas para revisión generadas/actualizadas: {$total}. No constituyen evidencia de copia.");
})->purpose('Detecta patrones de respuestas similares para revisión humana');

Artisan::command('dwh:benchmark', function (\App\Services\Dwh\AnalyticsService $analytics) {
    foreach ($analytics->benchmark() as $row) {
        $this->line($row['origen'].': '.$row['duracion_ms'].' ms · filas='.$row['filas']);
    }
    $this->warn('Benchmark exploratorio: comparar varias corridas bajo el mismo hardware y carga.');
})->purpose('Compara una consulta transaccional con su equivalente DWH');
