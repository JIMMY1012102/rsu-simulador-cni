@extends('dwh.shell')

@php
    $titulos = [
        'resumen' => ['Resumen general', 'Estado operativo y principales indicadores de la plataforma analítica.'],
        'modelo' => ['Modelo estrella', 'Estructura dimensional, hechos, dimensiones y reglas de acceso.'],
        'etl' => ['Procesos ETL', 'Historial de cargas, errores registrados y mediciones de rendimiento.'],
        'calidad' => ['Calidad de datos', 'Incidencias detectadas y señales que requieren revisión humana.'],
        'estabilidad' => ['Estabilidad', 'Criterios del semáforo y parámetros de variabilidad académica.'],
        'auditoria' => ['Auditoría y linaje', 'Trazabilidad de consultas, transformaciones y accesos al análisis.'],
        'configuracion' => ['Configuración analítica', 'Parámetros que se aplican a las próximas ejecuciones y cálculos.'],
    ];
    [$titulo, $descripcion] = $titulos[$seccion] ?? $titulos['resumen'];
@endphp

@section('dwh-page', $titulo)

@section('dwh-content')
<div class="dwh-page-heading">
    <div>
        <span class="dwh-eyebrow">Gobierno de datos · Colegio Nacional de Imperial</span>
        <h1>{{ $titulo }}</h1>
        <p>{{ $descripcion }}</p>
    </div>
</div>

@if($seccion === 'resumen')
    <div class="dwh-stat-grid">
        <article class="dwh-stat"><span>Última ejecución ETL</span><strong>{{ $etl->first()?->estado ? ucfirst($etl->first()->estado) : 'Sin datos' }}</strong></article>
        <article class="dwh-stat"><span>Ejecuciones registradas</span><strong>{{ $etl->count() }}</strong></article>
        <article class="dwh-stat"><span>Errores ETL recientes</span><strong>{{ $etlErrores->count() }}</strong></article>
        <article class="dwh-stat"><span>Registros de auditoría</span><strong>{{ $auditoria->count() }}</strong></article>
    </div>
    <section class="dwh-panel">
        <h2>Estado del Data Warehouse</h2>
        <p>Desde esta sección puedes acceder a la estructura dimensional, revisar las cargas ETL, supervisar la calidad y consultar la trazabilidad de la información.</p>
        <div class="dwh-callout">Los indicadores muestran los registros disponibles en las consultas recientes del panel. No representan un diagnóstico de disponibilidad del servidor ni sustituyen la revisión de cada proceso.</div>
        <div class="dwh-olap-links">
            <a href="{{ route('dwh.admin', ['seccion' => 'modelo']) }}">Revisar modelo estrella</a>
            <a href="{{ route('dwh.admin', ['seccion' => 'etl']) }}">Ver ejecuciones ETL</a>
            <a href="{{ route('dwh.admin', ['seccion' => 'calidad']) }}">Consultar calidad</a>
            <a href="{{ route('dwh.admin', ['seccion' => 'auditoria']) }}">Ver auditoría y linaje</a>
        </div>
    </section>
    <section class="dwh-panel">
        <h2>Últimas ejecuciones ETL</h2>
        @if($etl->isEmpty())<div class="dwh-empty">Todavía no hay ejecuciones registradas.</div>
        @else
            <div class="dwh-table-wrap"><table class="dwh-table"><thead><tr><th>Corrida</th><th>Estado</th><th>Cargados</th><th>Duplicados</th><th>Rechazados</th><th>Inicio</th></tr></thead><tbody>
            @foreach($etl->take(5) as $e)<tr><td>#{{ $e->id }}</td><td>{{ $e->estado }}</td><td>{{ $e->registros_cargados }}</td><td>{{ $e->duplicados }}</td><td>{{ $e->rechazados }}</td><td>{{ $e->iniciado_en }}</td></tr>@endforeach
            </tbody></table></div>
        @endif
    </section>
@elseif($seccion === 'modelo')
    <section class="dwh-panel">
        <h2>Arquitectura dimensional</h2>
        <p>El esquema utiliza un modelo estrella: las tablas de hechos almacenan eventos medibles y las dimensiones aportan el contexto para analizarlos.</p>
        <div class="dwh-grid">
            <div>
                <h3>Tablas de hechos</h3>
                <ul><li><code>dwh_fact_intentos</code>: resultados por intento.</li><li><code>dwh_fact_respuestas</code>: detalle de respuestas por pregunta.</li></ul>
            </div>
            <div>
                <h3>Dimensiones principales</h3>
                <ul><li>Alumno (con código enmascarado en vistas docentes).</li><li>Tiempo, simulacro y pregunta.</li><li>Carrera, sección/salón y tema.</li></ul>
            </div>
        </div>
        <div class="dwh-callout">La dimensión de carrera conserva historial mediante SCD Tipo 2: vigencias desde/hasta y una marca de versión actual. El ETL gestiona hechos históricos fuera de orden para evitar solapamientos.</div>
    </section>
    <section class="dwh-panel">
        <h2>Política de acceso por rol</h2>
        <div class="dwh-table-wrap"><table class="dwh-table"><thead><tr><th>Rol</th><th>Alcance analítico</th><th>Identificación</th></tr></thead><tbody>
        <tr><td>Estudiante</td><td>Solo su propio progreso y resultados.</td><td>Datos propios.</td></tr>
        <tr><td>Docente</td><td>Alumnos y métricas de su sección asignada.</td><td>Código de alumno enmascarado.</td></tr>
        <tr><td>Administrador</td><td>Gobierno DWH, calidad, ETL, auditoría y OLAP.</td><td>Acceso administrativo auditado.</td></tr>
        </tbody></table></div>
        <p class="dwh-help">Las rutas validan rol y cuenta activa. Las vistas docentes no exponen nombres ni usuarios.</p>
    </section>
    <section class="dwh-panel">
        <h2>Operaciones OLAP</h2>
        <p>Explora los datos mediante operaciones multidimensionales.</p>
        <div class="dwh-olap-links">@foreach(['drill-down','roll-up','slice','dice','pivot'] as $op)<a href="{{ route('dwh.olap', $op) }}">{{ strtoupper($op) }}</a>@endforeach</div>
    </section>
@elseif($seccion === 'etl')
    <section class="dwh-panel">
        <h2>Historial de ejecuciones</h2>
        @if($etl->isEmpty())<div class="dwh-empty">No hay ejecuciones ETL registradas.</div>@else
        <div class="dwh-table-wrap"><table class="dwh-table"><thead><tr><th>Corrida</th><th>Estado</th><th>Cargados</th><th>Duplicados</th><th>Rechazados</th><th>Inicio</th></tr></thead><tbody>
        @foreach($etl as $e)<tr><td>#{{ $e->id }}</td><td>{{ $e->estado }}</td><td>{{ $e->registros_cargados }}</td><td>{{ $e->duplicados }}</td><td>{{ $e->rechazados }}</td><td>{{ $e->iniciado_en }}</td></tr>@endforeach
        </tbody></table></div>@endif
    </section>
    <section class="dwh-panel">
        <h2>Errores ETL recientes</h2>
        @if($etlErrores->isEmpty())<div class="dwh-empty">No hay errores ETL registrados.</div>@else
        <div class="dwh-table-wrap"><table class="dwh-table"><thead><tr><th>Corrida</th><th>Tabla</th><th>Regla</th><th>Detalle</th><th>Fecha</th></tr></thead><tbody>
        @foreach($etlErrores as $error)<tr><td>{{ $error->etl_run_id }}</td><td>{{ $error->tabla_origen }}</td><td>{{ $error->regla }}</td><td>{{ $error->detalle }}</td><td>{{ $error->creado_en }}</td></tr>@endforeach
        </tbody></table></div>@endif
    </section>
    <section class="dwh-panel">
        <h2>Benchmark transaccional vs DWH</h2>
        @if($benchmark->isEmpty())<div class="dwh-empty">Aún no hay mediciones. Ejecuta el comando <code>dwh:benchmark</code> cuando corresponda.</div>@else
        <div class="dwh-table-wrap"><table class="dwh-table"><thead><tr><th>Consulta</th><th>Origen</th><th>Duración (ms)</th><th>Filas</th><th>Versión</th><th>Medido</th></tr></thead><tbody>
        @foreach($benchmark as $b)<tr><td>{{ $b->consulta }}</td><td>{{ $b->origen }}</td><td>{{ $b->duracion_ms }}</td><td>{{ $b->filas_resultado }}</td><td>{{ $b->version }}</td><td>{{ $b->medido_en }}</td></tr>@endforeach
        </tbody></table></div>@endif
    </section>
@elseif($seccion === 'calidad')
    <section class="dwh-panel">
        <h2>Reglas de calidad de datos</h2>
        <p class="dwh-help">Se muestran los hallazgos del último reporte de calidad disponible.</p>
        @if(empty($calidad))<div class="dwh-empty">No hay incidencias de calidad registradas.</div>@else
        <div class="dwh-table-wrap"><table class="dwh-table"><thead><tr><th>Tabla</th><th>Regla</th><th>Registros afectados</th></tr></thead><tbody>
        @foreach($calidad as $c)<tr><td>{{ $c['tabla'] }}</td><td>{{ $c['regla'] }}</td><td>{{ $c['afectados'] }}</td></tr>@endforeach
        </tbody></table></div>@endif
    </section>
    <section class="dwh-panel">
        <h2>Coincidencias de respuestas para revisión</h2>
        <p>Estas alertas detectan patrones similares entre intentos; no constituyen evidencia de copia ni una sanción automática. Requieren revisión humana y contexto académico.</p>
        @if($similitudes->isEmpty())<div class="dwh-empty">No hay alertas registradas.</div>@else
        <div class="dwh-table-wrap"><table class="dwh-table"><thead><tr><th>Intento A</th><th>Intento B</th><th>Preguntas compartidas</th><th>Coincidencia</th><th>Estado</th><th>Fecha</th></tr></thead><tbody>
        @foreach($similitudes as $s)<tr><td>{{ $s->intento_a }}</td><td>{{ $s->intento_b }}</td><td>{{ $s->preguntas_compartidas }}</td><td>{{ $s->coincidencia_respuestas !== null ? number_format((float) $s->coincidencia_respuestas*100,1).'%' : '—' }}</td><td>{{ strtoupper(str_replace('_',' ',$s->estado)) }}</td><td>{{ $s->detectado_en }}</td></tr>@endforeach
        </tbody></table></div>@endif
    </section>
@elseif($seccion === 'estabilidad')
    <section class="dwh-panel">
        <h2>Criterios del semáforo</h2>
        <p>El indicador de estabilidad utiliza el coeficiente de variación de los puntajes en simulacros comparables. Para emitir una clasificación se requieren al menos 3 simulacros válidos y cada uno debe tener 30 o más respuestas contestadas.</p>
        <div class="dwh-callout">Las respuestas correctas e incorrectas cuentan como contestadas. Las preguntas en blanco no cuentan para el mínimo de participación.</div>
        <div class="dwh-stat-grid">
            <article class="dwh-stat"><span>Umbral máximo verde</span><strong>{{ $config['estabilidad_cv_verde'] }}%</strong></article>
            <article class="dwh-stat"><span>Umbral máximo amarillo</span><strong>{{ $config['estabilidad_cv_amarillo'] }}%</strong></article>
            <article class="dwh-stat"><span>Simulacros mínimos</span><strong>3</strong></article>
            <article class="dwh-stat"><span>Respuestas mínimas</span><strong>30</strong></article>
        </div>
        <p class="dwh-help">Por debajo o igual al umbral verde: estable. Por encima del verde y hasta el amarillo: variación moderada. Por encima del amarillo: variación alta. Los casos que no cumplen participación suficiente quedan sin clasificación.</p>
        <a class="cni-button cni-button--primary" href="{{ route('dwh.admin', ['seccion' => 'configuracion']) }}">Ajustar umbrales</a>
    </section>
    <section class="dwh-panel">
        <h2>Detección de caídas bruscas</h2>
        <p>El ETL registra un evento cuando el puntaje cae al menos el porcentaje configurado respecto al intento anterior.</p>
        <div class="dwh-stat"><span>Caída mínima configurada</span><strong>{{ $config['caida_brusca_pct'] }}%</strong></div>
    </section>
@elseif($seccion === 'auditoria')
    <section class="dwh-panel">
        <h2>Linaje de datos reciente</h2>
        <p class="dwh-help">Relaciona columnas de destino con sus fuentes y reglas de transformación.</p>
        @if($linaje->isEmpty())<div class="dwh-empty">Aún no hay registros de linaje.</div>@else
        <div class="dwh-table-wrap"><table class="dwh-table"><thead><tr><th>Destino</th><th>Columna</th><th>Origen</th><th>Regla</th><th>Corrida</th></tr></thead><tbody>
        @foreach($linaje as $l)<tr><td>{{ $l->tabla_destino }}</td><td>{{ $l->columna_destino }}</td><td>{{ $l->tabla_origen }}.{{ $l->columna_origen }}</td><td>{{ $l->regla_transformacion }}</td><td>{{ $l->etl_run_id }}</td></tr>@endforeach
        </tbody></table></div>@endif
    </section>
    <section class="dwh-panel">
        <h2>Registro de auditoría</h2>
        @if($auditoria->isEmpty())<div class="dwh-empty">No hay consultas auditadas.</div>@else
        <div class="dwh-table-wrap"><table class="dwh-table"><thead><tr><th>Usuario</th><th>Rol</th><th>Acción</th><th>Recurso</th><th>Fecha</th></tr></thead><tbody>
        @foreach($auditoria as $a)<tr><td>{{ $a->usuario_id }}</td><td>{{ $a->rol }}</td><td>{{ $a->accion }}</td><td>{{ $a->recurso }}</td><td>{{ $a->consultado_en }}</td></tr>@endforeach
        </tbody></table></div>@endif
    </section>
@elseif($seccion === 'configuracion')
    <section class="dwh-panel">
        <h2>Parámetros de calidad y estabilidad</h2>
        <p class="dwh-help">Los cambios se aplican a las próximas ejecuciones y cálculos; no modifican resultados históricos.</p>
        <form method="POST" action="{{ route('dwh.admin.configuracion') }}">@csrf
            <div class="dwh-form-grid">
                <div class="dwh-field"><label for="calidad_min_respuestas">Mínimo de respuestas válidas por pregunta</label><select id="calidad_min_respuestas" name="calidad_min_respuestas">@foreach([10,20,30,50] as $v)<option value="{{ $v }}" @selected((int)old('calidad_min_respuestas',$config['calidad_min_respuestas'])===$v)>{{ $v }} respuestas</option>@endforeach</select><small>Solo cuenta respuestas correctas e incorrectas. La discriminación usa correlación punto-biserial corregida y es un indicador exploratorio.</small></div>
                <div class="dwh-field"><label for="estabilidad_cv_verde">Variación máxima para verde</label><select id="estabilidad_cv_verde" name="estabilidad_cv_verde">@foreach([5,10,15] as $v)<option value="{{ $v }}" @selected((int)old('estabilidad_cv_verde',$config['estabilidad_cv_verde'])===$v)>{{ $v }}%</option>@endforeach</select></div>
                <div class="dwh-field"><label for="estabilidad_cv_amarillo">Variación máxima para amarillo</label><select id="estabilidad_cv_amarillo" name="estabilidad_cv_amarillo">@foreach([15,20,25,30] as $v)<option value="{{ $v }}" @selected((int)old('estabilidad_cv_amarillo',$config['estabilidad_cv_amarillo'])===$v)>{{ $v }}%</option>@endforeach</select><small>Debe ser igual o mayor que el umbral verde.</small></div>
                <div class="dwh-field"><label for="caida_brusca_pct">Caída mínima respecto al intento anterior</label><select id="caida_brusca_pct" name="caida_brusca_pct">@foreach([10,15,20,25,30] as $v)<option value="{{ $v }}" @selected((int)old('caida_brusca_pct',$config['caida_brusca_pct'])===$v)>{{ $v }}%</option>@endforeach</select></div>
            </div>
            <button class="dwh-submit" type="submit">Guardar configuración</button>
        </form>
    </section>
    <section class="dwh-panel">
        <h2>Metas y puntajes de ingreso por carrera</h2>
        <p class="dwh-help">Registra un rango verificable de puntajes por proceso de admisión. Marca los datos de ejemplo como simulados; no se generan probabilidades automáticas de ingreso.</p>
        @if($carreras->isEmpty())<div class="dwh-empty">No hay carreras sincronizadas en el DWH. Ejecuta el ETL cuando el catálogo institucional tenga registros.</div>@endif
        <form method="POST" action="{{ route('dwh.admin.puntajes-ingreso') }}">@csrf
            <div class="dwh-form-grid">
                <div class="dwh-field"><label for="carrera_origen_id">Carrera</label><select id="carrera_origen_id" name="carrera_origen_id" required @disabled($carreras->isEmpty())><option value="">Selecciona una carrera</option>@foreach($carreras as $c)<option value="{{ $c->carrera_origen_id }}">{{ $c->carrera_nombre }}</option>@endforeach</select></div>
                <div class="dwh-field"><label for="proceso_admision">Proceso de admisión</label><input id="proceso_admision" name="proceso_admision" type="text" required pattern="[0-9]{4}-(I|II)" placeholder="2027-I"></div>
                <div class="dwh-field"><label for="puntaje_minimo">Puntaje mínimo</label><input id="puntaje_minimo" name="puntaje_minimo" type="number" min="0" max="100000" step="0.001" required></div>
                <div class="dwh-field"><label for="puntaje_maximo">Puntaje máximo</label><input id="puntaje_maximo" name="puntaje_maximo" type="number" min="0" max="100000" step="0.001" required></div>
                <div class="dwh-field"><label for="fuente">Fuente verificable</label><input id="fuente" name="fuente" type="text" maxlength="255" required placeholder="Documento institucional, URL o resolución"></div>
                <div class="dwh-field"><label for="vigente_desde">Vigente desde</label><input id="vigente_desde" name="vigente_desde" type="date"></div>
                <div class="dwh-field"><label for="vigente_hasta">Vigente hasta</label><input id="vigente_hasta" name="vigente_hasta" type="date"></div>
            </div>
            <label class="dwh-checkbox"><input type="checkbox" name="es_simulado" value="1"> Este puntaje es SIMULADO (dato de ejemplo)</label>
            <button class="dwh-submit" type="submit" @disabled($carreras->isEmpty())>Guardar puntaje referencial</button>
        </form>
        @if($puntajesIngreso->isNotEmpty())
            <h3>Puntajes configurados</h3>
            <div class="dwh-table-wrap"><table class="dwh-table"><thead><tr><th>Carrera</th><th>Proceso</th><th>Mínimo</th><th>Máximo</th><th>Fuente</th><th>Origen</th></tr></thead><tbody>
            @foreach($puntajesIngreso as $p)<tr><td>{{ $p->carrera_nombre }}</td><td>{{ $p->proceso_admision ?: 'Histórico sin proceso' }}</td><td>{{ $p->puntaje_minimo ?? $p->puntaje_referencial }}</td><td>{{ $p->puntaje_maximo ?? 'No registrado' }}</td><td>{{ $p->fuente }}</td><td>{{ $p->es_simulado ? 'SIMULADO' : 'Fuente declarada' }}</td></tr>@endforeach
            </tbody></table></div>
        @endif
    </section>
@endif
@endsection
