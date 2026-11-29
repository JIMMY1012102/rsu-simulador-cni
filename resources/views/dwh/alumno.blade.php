<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mi analítica CNI</title><style>body{font-family:system-ui;background:#f4f6fa;color:#182230;margin:0}.wrap{max-width:1050px;margin:auto;padding:28px}.card{background:#fff;padding:20px;border:1px solid #e5eaf1;border-radius:14px;margin:14px 0}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:9px;border-bottom:1px solid #eee}.green{color:#15803d}.yellow{color:#a16207}.red{color:#b91c1c}.grey{color:#64748b}</style></head><body><main class="wrap"><h1>Mi progreso académico</h1><p>Información analítica personal obtenida del Data Warehouse CNI.</p><section class="card"><h2>Semáforo de estabilidad</h2><h3 class="{{ $estabilidad['semaforo'] }}">{{ strtoupper($estabilidad['semaforo']) }}</h3><p>{{ $estabilidad['simulacros'] }} simulacros válidos analizados (mínimo {{ $estabilidad['respuestas_minimas'] }} respuestas contestadas por simulacro). @if($estabilidad['variacion'] !== null) Variación: {{ $estabilidad['variacion'] }}%. @else Se requieren al menos 3 simulacros válidos para calcular la estabilidad. @endif</p><small>Regla heurística: coeficiente de variación menor a 10% verde, hasta 20% amarillo y mayor a 20% rojo. No es una predicción de admisión.</small></section><section class="card"><h2>Temas por reforzar</h2><table><tr><th>Tema</th><th>Respuestas</th><th>Fallas</th><th>Puntos perdidos</th><th>Tasa</th></tr>@forelse($temas as $t)<tr><td>{{ $t->tema_nombre }}</td><td>{{ $t->respuestas }}</td><td>{{ $t->fallas }}</td><td>{{ number_format((float) $t->puntos_perdidos, 3) }}</td><td>{{ number_format($t->tasa_falla*100,1) }}%</td></tr>@empty<tr><td colspan="5">Aún no hay suficientes respuestas contestadas.</td></tr>@endforelse</table></section><section class="card"><h2>Plan de estudio optimizado (PSO)</h2><form method="POST" action="{{ route('dwh.alumno.plan') }}">@csrf<label>Horas disponibles por semana <input type="number" name="horas_disponibles" min="1" max="60" required></label><button>Generar plan</button></form>@if($errors->has('plan'))<p>{{ $errors->first('plan') }}</p>@endif@if(session('status'))<p>{{ session('status') }}</p>@endif<p>La mejora no se proyecta como porcentaje: se calcula con resultados posteriores reales. Los puntajes de ingreso requieren fuentes oficiales.</p>@foreach($planes as $p)<p>Plan #{{ $p->id }} · {{ $p->horas_disponibles }} horas · {{ $p->generado_en }}</p>
@php
$metaPso = $p->parametros_decodificados ?? [];
$seriePso = $metaPso['convergencia'] ?? [];
$minPso = count($seriePso) ? min($seriePso) : 0;
$maxPso = count($seriePso) ? max($seriePso) : 0;
$coordsPso = collect($seriePso)->values()->map(function ($valor, $indice) use ($seriePso, $minPso, $maxPso) {
    $x = count($seriePso) > 1 ? ($indice / (count($seriePso) - 1)) * 300 : 0;
    $y = $maxPso > $minPso ? 75 - ((($valor - $minPso) / ($maxPso - $minPso)) * 65) : 42;
    return round($x, 1).','.round($y, 1);
})->implode(' ');
$comparacionPso = $metaPso['comparacion'] ?? [];
@endphp
<details><summary>Algoritmo en acción · convergencia PSO</summary>
<p>40 partículas · 60 iteraciones · función objetivo interna (no representa puntaje de admisión).</p>
@if(count($seriePso))
<svg viewBox="0 0 320 90" role="img" aria-label="Convergencia del valor objetivo del algoritmo PSO" style="width:100%;max-width:520px;height:auto;background:#f8fafc;border-radius:8px"><polyline points="{{ $coordsPso }}" fill="none" stroke="#2563eb" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
@else<p>No hay historial de convergencia para este plan.</p>@endif
@if(isset($comparacionPso['linea_base_voraz_score']))
<p>Línea base voraz: {{ $comparacionPso['linea_base_voraz_score'] }} · PSO: {{ $comparacionPso['pso_score'] }} · Diferencia del objetivo: {{ $comparacionPso['diferencia_porcentual'] ?? 'No disponible' }}%</p>
@endif
<p>La comparación evalúa la función matemática de asignación de horas; no demuestra mejora académica.</p>
</details>
<table><tr><th>Tema</th><th>Horas asignadas</th><th>Falla base</th></tr>@foreach($p->detalles as $d)<tr><td>{{ $d->tema_nombre }}</td><td>{{ $d->horas_asignadas }}</td><td>{{ number_format($d->tasa_falla_base*100,1) }}%</td></tr>@endforeach</table>@endforeach</section><section class="card"><h2>Evolución y fallas</h2>
@if($evolucion->isNotEmpty())
@php
$puntajes = $evolucion->pluck('puntaje')->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v)->values();
$minPuntaje = $puntajes->isNotEmpty() ? $puntajes->min() : 0;
$maxPuntaje = $puntajes->isNotEmpty() ? $puntajes->max() : 0;
$coordsEvolucion = collect($evolucion)->values()->map(function ($e, $i) use ($evolucion, $minPuntaje, $maxPuntaje) {
    $x = count($evolucion) > 1 ? ($i / (count($evolucion) - 1)) * 500 : 250;
    $valor = (float) ($e->puntaje ?? 0);
    $y = $maxPuntaje > $minPuntaje ? 110 - ((($valor - $minPuntaje) / ($maxPuntaje - $minPuntaje)) * 90) : 65;
    return round($x, 1).','.round($y, 1);
})->implode(' ');
@endphp
<svg viewBox="0 0 520 130" role="img" aria-label="Evolución de puntajes; puntos rojos indican intentos con respuestas incorrectas" style="width:100%;height:auto;background:#f8fafc;border-radius:8px">
<polyline points="{{ $coordsEvolucion }}" fill="none" stroke="#2563eb" stroke-width="2.5"/>
@foreach($evolucion as $i => $e)
@php
$x = count($evolucion) > 1 ? ($i / (count($evolucion) - 1)) * 500 : 250;
$valor = (float) ($e->puntaje ?? 0);
$y = $maxPuntaje > $minPuntaje ? 110 - ((($valor - $minPuntaje) / ($maxPuntaje - $minPuntaje)) * 90) : 65;
@endphp
<circle cx="{{ $x }}" cy="{{ $y }}" r="4" fill="{{ (int)$e->incorrectas > 0 ? '#dc2626' : '#16a34a' }}"><title>{{ $e->fecha_fin }} · {{ $e->puntaje }} puntos · {{ $e->incorrectas }} incorrectas</title></circle>
@endforeach
</svg><p><small>Los puntos rojos indican intentos con respuestas incorrectas; verdes, sin incorrectas registradas.</small></p>
@endif
<table><tr><th>Fecha</th><th>Puntaje</th><th>Incorrectas</th></tr>@foreach($evolucion as $e)<tr><td>{{ $e->fecha_fin }}</td><td>{{ $e->puntaje }}</td><td>{{ $e->incorrectas }}</td></tr>@endforeach</table></section><section class="card"><h2>Rango de puntajes de ingreso</h2>
<p>El puntaje mínimo y el máximo forman un solo rango histórico de ingresantes para cada carrera y proceso de admisión. Tu resultado solo se compara cuando proviene de un simulacro con la misma escala: 100 preguntas, 20 puntos por correcta, -1.125 por incorrecta y 0 por respuesta en blanco.</p>
@if($ultimoPuntaje !== null)
<p><strong>Último puntaje comparable:</strong> {{ number_format((float) $ultimoPuntaje, 3) }} puntos · {{ $fechaPuntajeComparable }}</p>
@elseif($hayIntentosCarrera)
<p class="yellow">Tienes intentos registrados para esta carrera, pero no se encontró uno con la misma escala de puntuación. No se realiza una comparación para evitar resultados engañosos.</p>
@else
<p class="grey">Aún no tienes un simulacro finalizado y comparable asociado a esta carrera.</p>
@endif
@forelse($meta as $m)
<div style="border-top:1px solid #e5eaf1;padding-top:14px;margin-top:14px">
<p><strong>{{ $m->carrera_nombre }}</strong> · Proceso {{ $m->proceso_admision ?: 'sin identificar' }}</p>
<p>Rango histórico: <strong>{{ number_format((float) ($m->puntaje_minimo ?? $m->puntaje_referencial), 3) }}</strong> (último ingresante) a <strong>{{ $m->puntaje_maximo !== null ? number_format((float) $m->puntaje_maximo, 3) : 'No registrado' }}</strong> (primer ingresante).</p>
<p><small>{{ $m->es_simulado ? 'DATOS SIMULADOS' : 'Fuente: '.$m->fuente }}</small></p>
@if($m->estado_comparacion === 'por_debajo')
<p class="red"><strong>Por debajo del rango histórico.</strong> Te faltan {{ number_format((float) $m->brecha, 3) }} puntos para alcanzar el puntaje mínimo observado.</p>
@elseif($m->estado_comparacion === 'dentro_rango')
<p class="green"><strong>Dentro del rango histórico de ingresantes.</strong> Tu puntaje se encuentra entre el mínimo y el máximo registrados, incluidos ambos extremos.</p>
@elseif($m->estado_comparacion === 'por_encima')
<p class="green"><strong>Por encima del rango histórico.</strong> Superas el puntaje máximo observado por {{ number_format((float) $m->exceso, 3) }} puntos.</p>
@elseif($m->estado_comparacion === 'rango_incompleto')
<p class="yellow">No se puede clasificar: falta uno de los extremos del rango de referencia.</p>
@else
<p class="grey">No hay un puntaje de simulacro comparable para realizar la clasificación.</p>
@endif
</div>
@empty
<p>No hay un rango de puntajes vigente y configurado para la carrera asociada a tus intentos.</p>
@endforelse
<p><small>Esta comparación es referencial e histórica; estar dentro o por encima del rango no garantiza una vacante. La admisión depende también de las vacantes y de los resultados del proceso correspondiente.</small></p>
</section><a href="{{ route('panel') }}">Volver</a></main></body></html>