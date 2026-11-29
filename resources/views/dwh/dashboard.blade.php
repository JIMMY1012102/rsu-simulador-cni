<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Analítica CNI · DWH</title>
<style>
body{font-family:system-ui,-apple-system,sans-serif;background:#f4f6fa;color:#182230;margin:0}.wrap{max-width:1180px;margin:auto;padding:32px 20px}.top{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}.muted{color:#64748b}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:16px;margin:24px 0}.card{background:white;border:1px solid #e5eaf1;border-radius:16px;padding:20px;box-shadow:0 5px 18px #14213d0a}.kpi{font-size:30px;font-weight:750;margin-top:8px}.columns{display:grid;grid-template-columns:1.4fr 1fr;gap:16px}@media(max-width:760px){.columns{grid-template-columns:1fr}}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:11px 8px;border-bottom:1px solid #edf0f4;font-size:14px}.tag{display:inline-block;background:#e9f1ff;color:#2454a6;padding:5px 9px;border-radius:20px;font-size:12px}
</style></head>
<body><main class="wrap">
<div class="top"><div><span class="tag">DATA WAREHOUSE · CNI</span><h1>Panel analítico</h1><p class="muted">Indicadores calculados exclusivamente desde las tablas dwh_*.</p></div><span>@if($user->rol === 'estudiante') <a href="{{ route('dwh.alumno') }}">Mi analítica</a> @elseif($user->rol === 'docente') <a href="{{ route('dwh.docente') }}">Analítica docente</a> @elseif($user->rol === 'admin') <a href="{{ route('dwh.admin') }}">Administración DWH</a> @endif <a href="{{ route('panel') }}">Volver al panel</a></span></div>
<section class="grid">
<div class="card"><div class="muted">Intentos analizados</div><div class="kpi">{{ number_format($kpis['intentos']) }}</div></div>
<div class="card"><div class="muted">Puntaje promedio</div><div class="kpi">{{ $kpis['promedio'] === null ? '—' : number_format((float)$kpis['promedio'],2) }}</div></div>
<div class="card"><div class="muted">{{ $user->rol === 'estudiante' ? 'Respuestas analizadas' : 'Alumnos analizados' }}</div><div class="kpi">{{ number_format($user->rol === 'estudiante' ? $kpis['respuestas'] : $kpis['alumnos']) }}</div></div>
</section>
<div class="columns">
<section class="card"><h2>Evolución del rendimiento</h2><table><thead><tr><th>Fecha</th><th>Promedio</th><th>Intentos</th></tr></thead><tbody>
@forelse($evolucion as $r)<tr><td>{{ $r->fecha }}</td><td>{{ number_format((float)$r->promedio,2) }}</td><td>{{ $r->intentos }}</td></tr>@empty<tr><td colspan="3" class="muted">Aún no hay datos cargados. Ejecuta el ETL.</td></tr>@endforelse
</tbody></table></section>
<section class="card"><h2>Temas con más fallas</h2><table><thead><tr><th>Tema</th><th>Fallas</th><th>Puntos perdidos</th><th>Respuestas</th></tr></thead><tbody>
@forelse($temas as $t)<tr><td>{{ $t->tema_nombre }}</td><td>{{ $t->fallas }}</td><td>{{ number_format((float) $t->puntos_perdidos, 3) }}</td><td>{{ $t->respuestas }}</td></tr>@empty<tr><td colspan="4" class="muted">Sin respuestas contestadas analizadas.</td></tr>@endforelse
</tbody></table></section></div>
@if($user->rol === 'admin')<section class="card" style="margin-top:16px"><h2>Procesos ETL</h2><table><thead><tr><th>Proceso</th><th>Estado</th><th>Inicio</th><th>Leídos</th><th>Cargados</th><th>Duplicados</th><th>Rechazados</th></tr></thead><tbody>
@forelse($etl as $e)<tr><td>{{ $e->proceso }}</td><td>{{ $e->estado }}</td><td>{{ $e->iniciado_en }}</td><td>{{ $e->registros_leidos }}</td><td>{{ $e->registros_cargados }}</td><td>{{ $e->duplicados }}</td><td>{{ $e->rechazados }}</td></tr>@empty<tr><td colspan="7" class="muted">No hay ejecuciones registradas.</td></tr>@endforelse
</tbody></table></section>@endif
<p class="muted">Los códigos de alumno seudonimizan la identidad. Los datos de origen siguen siendo datos institucionales; no se generan datos ficticios en este panel.</p>
</main></body></html>
