<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Administración DWH</title>
<style>
body{font-family:system-ui;background:#f4f6fa;color:#182230;margin:0}.wrap{max-width:1100px;margin:auto;padding:28px}
.card{background:#fff;border:1px solid #e5eaf1;border-radius:14px;padding:20px;margin:14px 0}
table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:9px;border-bottom:1px solid #eee}
details{border:1px solid #dbe3ed;border-radius:10px;padding:14px;margin:12px 0;background:#fff}
summary{font-weight:700;cursor:pointer}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-top:16px}
label{display:block;font-weight:600}select{display:block;width:100%;padding:10px;margin-top:6px;border:1px solid #cbd5e1;border-radius:8px;background:#fff}
button{background:#173f70;color:#fff;border:0;border-radius:8px;padding:11px 18px;font-weight:700;cursor:pointer;margin-top:16px}
.muted{color:#64748b;font-size:.92rem}.success{background:#ecfdf5;color:#166534;padding:12px;border-radius:8px}.error{color:#b91c1c}
</style>
</head>
<body><main class="wrap">
<h1>Administración del Data Warehouse</h1>
<p class="muted">Panel de gobierno, calidad, procesos y configuración del análisis.</p>
@if(session('status'))<p class="success">{{ session('status') }}</p>@endif
@if($errors->any())<div class="card error"><strong>Revisa la configuración:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<section class="card"><h2>Métricas globales</h2><p>Planes generados: {{ $planes }} · Alumnos con mejora observada: {{ $mejoras }}</p><p class="muted">Se cuenta un alumno cuando el primer simulacro posterior comparable a su plan más reciente supera su último simulacro previo; ambos intentos deben tener la misma escala de puntuación. Es una asociación temporal y no demuestra causalidad del plan PSO.</p></section>

<section class="card">
<h2>Instalador rápido · Configuración analítica</h2>
<p class="muted">Abre cada bloque, selecciona los valores y guarda. Los valores iniciales conservan los criterios actuales del proyecto. Los cambios se aplican a las próximas ejecuciones/cálculos.</p>
<form method="POST" action="{{ route('dwh.admin.configuracion') }}">@csrf
<details open>
<summary>Calidad de preguntas</summary>
<div class="grid"><div><label for="calidad_min_respuestas">Mínimo de respuestas válidas por pregunta</label>
<select id="calidad_min_respuestas" name="calidad_min_respuestas">
@foreach([10,20,30,50] as $v)<option value="{{ $v }}" @selected((int)old('calidad_min_respuestas',$config['calidad_min_respuestas'])===$v)>{{ $v }} respuestas</option>@endforeach
</select><p class="muted">Solo cuenta respuestas correctas e incorrectas. La discriminación se estima mediante correlación punto-biserial corregida y debe interpretarse como indicador exploratorio.</p></div></div>
</details>
<details>
<summary>Semáforo de estabilidad</summary>
<div class="grid">
<div><label for="estabilidad_cv_verde">Variación máxima para verde</label><select id="estabilidad_cv_verde" name="estabilidad_cv_verde">@foreach([5,10,15] as $v)<option value="{{ $v }}" @selected((int)old('estabilidad_cv_verde',$config['estabilidad_cv_verde'])===$v)>{{ $v }}%</option>@endforeach</select></div>
<div><label for="estabilidad_cv_amarillo">Variación máxima para amarillo</label><select id="estabilidad_cv_amarillo" name="estabilidad_cv_amarillo">@foreach([15,20,25,30] as $v)<option value="{{ $v }}" @selected((int)old('estabilidad_cv_amarillo',$config['estabilidad_cv_amarillo'])===$v)>{{ $v }}%</option>@endforeach</select></div>
</div><p class="muted">Por encima del umbral amarillo se muestra rojo. Para estabilidad se exigen 3 simulacros comparables, cada uno con al menos 30 respuestas contestadas; los intentos de menor participación siguen contando en participación, no en el CV.</p>
</details>
<details>
<summary>Detección de caídas bruscas</summary>
<div class="grid"><div><label for="caida_brusca_pct">Caída mínima respecto al intento anterior</label><select id="caida_brusca_pct" name="caida_brusca_pct">@foreach([10,15,20,25,30] as $v)<option value="{{ $v }}" @selected((int)old('caida_brusca_pct',$config['caida_brusca_pct'])===$v)>{{ $v }}%</option>@endforeach</select><p class="muted">El ETL registrará un evento si el puntaje cae al menos este porcentaje.</p></div></div>
</details>
<button type="submit">Guardar configuración</button>
</form>
</section>

<section class="card"><h2>Accesos y política de enmascaramiento</h2><table><tr><th>Rol</th><th>Acceso analítico</th><th>Identificación</th></tr><tr><td>Estudiante</td><td>Solo su propio progreso, temas y planes</td><td>Datos propios</td></tr><tr><td>Docente</td><td>Alumnos y métricas de su sección</td><td>Código de alumno enmascarado</td></tr><tr><td>Administrador</td><td>Gobierno DWH, calidad, ETL, auditoría y OLAP</td><td>Acceso administrativo auditado</td></tr></table><p class="muted">Las rutas validan rol y cuenta activa. Las vistas docentes no exponen nombres ni usuarios; los accesos analíticos se registran en auditoría.</p></section>

<section class="card"><h2>Calidad de datos</h2><table><tr><th>Tabla</th><th>Regla</th><th>Afectados</th></tr>@foreach($calidad as $c)<tr><td>{{ $c['tabla'] }}</td><td>{{ $c['regla'] }}</td><td>{{ $c['afectados'] }}</td></tr>@endforeach</table></section>
<section class="card"><h2>Procesos ETL</h2><table><tr><th>Corrida</th><th>Estado</th><th>Cargados</th><th>Duplicados</th><th>Rechazados</th><th>Inicio</th></tr>@foreach($etl as $e)<tr><td>{{ $e->id }}</td><td>{{ $e->estado }}</td><td>{{ $e->registros_cargados }}</td><td>{{ $e->duplicados }}</td><td>{{ $e->rechazados }}</td><td>{{ $e->iniciado_en }}</td></tr>@endforeach</table></section>
<section class="card"><h2>Errores ETL recientes</h2>@if($etlErrores->isEmpty())<p class="muted">No hay errores ETL registrados.</p>@else<table><tr><th>Corrida</th><th>Tabla</th><th>Regla</th><th>Detalle</th><th>Fecha</th></tr>@foreach($etlErrores as $error)<tr><td>{{ $error->etl_run_id }}</td><td>{{ $error->tabla_origen }}</td><td>{{ $error->regla }}</td><td>{{ $error->detalle }}</td><td>{{ $error->creado_en }}</td></tr>@endforeach</table>@endif</section>
<section class="card"><h2>Modelo dimensional, linaje y SCD Tipo 2</h2><p class="muted">El esquema estrella separa dimensiones y hechos. La dimensión carrera conserva versiones históricas con vigencia desde/hasta y una marca de versión actual; el ETL divide intervalos al recibir hechos históricos fuera de orden para evitar solapamientos.</p>@if($linaje->isNotEmpty())<h3>Linaje reciente</h3><table><tr><th>Destino</th><th>Columna</th><th>Origen</th><th>Regla</th><th>Corrida</th></tr>@foreach($linaje as $l)<tr><td>{{ $l->tabla_destino }}</td><td>{{ $l->columna_destino }}</td><td>{{ $l->tabla_origen }}.{{ $l->columna_origen }}</td><td>{{ $l->regla_transformacion }}</td><td>{{ $l->etl_run_id }}</td></tr>@endforeach</table>@else<p class="muted">Aún no hay registros de linaje.</p>@endif</section>
<section class="card"><h2>Benchmark transaccional vs DWH</h2>@if($benchmark->isEmpty())<p class="muted">Aún no hay mediciones. Ejecuta el comando dwh:benchmark.</p>@else<table><tr><th>Consulta</th><th>Origen</th><th>Duración (ms)</th><th>Filas</th><th>Versión</th><th>Medido</th></tr>@foreach($benchmark as $b)<tr><td>{{ $b->consulta }}</td><td>{{ $b->origen }}</td><td>{{ $b->duracion_ms }}</td><td>{{ $b->filas_resultado }}</td><td>{{ $b->version }}</td><td>{{ $b->medido_en }}</td></tr>@endforeach</table>@endif</section>
<section class="card"><h2>Auditoría</h2><table><tr><th>Usuario</th><th>Rol</th><th>Acción</th><th>Recurso</th><th>Fecha</th></tr>@foreach($auditoria as $a)<tr><td>{{ $a->usuario_id }}</td><td>{{ $a->rol }}</td><td>{{ $a->accion }}</td><td>{{ $a->recurso }}</td><td>{{ $a->consultado_en }}</td></tr>@endforeach</table></section>
<section class="card"><h2>Coincidencias de respuestas para revisión</h2><p class="muted">Estas alertas detectan patrones similares entre intentos; no constituyen evidencia de copia ni una sanción automática. Requieren revisión humana y contexto académico.</p>@if($similitudes->isEmpty())<p class="muted">No hay alertas registradas.</p>@else<table><tr><th>Intento A</th><th>Intento B</th><th>Preguntas compartidas</th><th>Coincidencia</th><th>Estado</th><th>Fecha</th></tr>@foreach($similitudes as $s)<tr><td>{{ $s->intento_a }}</td><td>{{ $s->intento_b }}</td><td>{{ $s->preguntas_compartidas }}</td><td>{{ $s->coincidencia_respuestas !== null ? number_format((float) $s->coincidencia_respuestas*100,1).'%' : '—' }}</td><td>{{ strtoupper(str_replace('_',' ',$s->estado)) }}</td><td>{{ $s->detectado_en }}</td></tr>@endforeach</table>@endif</section>
<section class="card"><h2>Consultas OLAP</h2>@foreach(['drill-down','roll-up','slice','dice','pivot'] as $op)<a style="margin-right:12px" href="{{ route('dwh.olap',$op) }}">{{ $op }}</a>@endforeach</section>
<section class="card"><h2>Metas y puntajes de ingreso por carrera</h2>
<p class="muted">Selecciona una carrera sincronizada, registra el puntaje mínimo y máximo y cita la fuente. Marca SIMULADO cuando sea un dato de ejemplo. No se generan probabilidades de ingreso automáticas.</p>
@if($carreras->isEmpty())
<p class="muted">No hay carreras sincronizadas en el DWH. Ejecuta el ETL cuando el catálogo institucional de carreras tenga registros; no se pueden configurar metas para carreras inexistentes.</p>
@endif
<form method="POST" action="{{ route('dwh.admin.puntajes-ingreso') }}">@csrf
<div class="grid">
<div><label for="carrera_origen_id">Carrera</label><select id="carrera_origen_id" name="carrera_origen_id" required @disabled($carreras->isEmpty())><option value="">Selecciona una carrera</option>@foreach($carreras as $c)<option value="{{ $c->carrera_origen_id }}">{{ $c->carrera_nombre }}</option>@endforeach</select></div>
<div><label for="proceso_admision">Proceso de admisión</label><input id="proceso_admision" name="proceso_admision" type="text" required pattern="[0-9]{4}-(I|II)" placeholder="2027-I" title="Formato: 2027-I o 2027-II"></div>
<div><label for="puntaje_minimo">Puntaje mínimo (último ingresante)</label><input id="puntaje_minimo" name="puntaje_minimo" type="number" min="0" max="100000" step="0.001" required></div>
<div><label for="puntaje_maximo">Puntaje máximo (primer ingresante)</label><input id="puntaje_maximo" name="puntaje_maximo" type="number" min="0" max="100000" step="0.001" required></div>
<div><label for="fuente">Fuente verificable / referencia</label><input id="fuente" name="fuente" type="text" maxlength="255" required placeholder="Documento institucional, URL o resolución"></div>
<div><label for="vigente_desde">Vigente desde</label><input id="vigente_desde" name="vigente_desde" type="date"></div>
<div><label for="vigente_hasta">Vigente hasta</label><input id="vigente_hasta" name="vigente_hasta" type="date"></div>
</div>
<label style="margin-top:14px"><input type="checkbox" name="es_simulado" value="1"> Este puntaje es SIMULADO (dato de ejemplo)</label>
<button type="submit" @disabled($carreras->isEmpty())>Guardar puntaje referencial</button>
</form>
@if($puntajesIngreso->isNotEmpty())
<h3>Puntajes configurados</h3><table><tr><th>Carrera</th><th>Proceso</th><th>Mínimo</th><th>Máximo</th><th>Fuente</th><th>Origen</th></tr>@foreach($puntajesIngreso as $p)<tr><td>{{ $p->carrera_nombre }}</td><td>{{ $p->proceso_admision ?: 'Histórico sin proceso' }}</td><td>{{ $p->puntaje_minimo ?? $p->puntaje_referencial }}</td><td>{{ $p->puntaje_maximo ?? 'No registrado' }}</td><td>{{ $p->fuente }}</td><td>{{ $p->es_simulado ? 'SIMULADO' : 'Fuente declarada' }}</td></tr>@endforeach</table>
@endif
</section>
<a href="{{ route('panel') }}">Volver</a>
</main></body></html>
