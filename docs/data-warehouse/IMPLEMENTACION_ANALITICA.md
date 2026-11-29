# Extensión analítica DWH CNI

## Instalación
Aplicar las migraciones DWH pendientes de forma explícita y en orden:
`php artisan migrate --path=database/migrations/dwh/2026_11_29_000002_create_dwh_analytics_layer.php`
`php artisan migrate --path=database/migrations/dwh/2026_11_29_000003_create_dwh_configuration.php`

La tercera migración crea `dwh_configuracion` con valores predeterminados compatibles con el comportamiento actual. No ejecutar `migrate:fresh` ni borrar tablas.

Comandos:
- `php artisan dwh:etl`: carga incremental, staging, detección de caída brusca, linaje y refresco de resúmenes diarios.
- `php artisan dwh:calidad --min-respuestas=20`: calcula dificultad descriptiva y registra controles de calidad.
- `php artisan dwh:similitudes`: genera alertas de patrones similares para revisión humana.
- `php artisan dwh:benchmark`: compara una consulta de conteo equivalente en OLTP y DWH y registra tiempos exploratorios.

## Rutas protegidas
- `/analitica/alumno`: solo estudiante autenticado; su propio rendimiento.
- `/analitica/alumno/plan`: POST, genera plan PSO con horas disponibles (1–60).
- `/analitica/docente`: solo docente; sección asignada y códigos seudonimizados.
- `/analitica/admin`: solo admin; ETL, calidad, auditoría, métricas e instalador de configuración desplegable.
- `POST /analitica/admin/configuracion`: solo admin; guarda umbrales validados y limitados a opciones predefinidas.
- `/analitica/olap/{operacion}`: solo admin; drill-down, roll-up, slice, dice y pivot.

## Criterios y límites
- Estabilidad: coeficiente de variación de hasta 10% verde, hasta 20% amarillo y superior rojo; menos de tres intentos gris. Es una regla heurística, no una predicción de admisión.
- Evento de falla: el ETL registra una caída de al menos 20% respecto del intento anterior comparable. No crea eventos duplicados porque solo procesa hechos nuevos.
- PSO: 40 partículas y 60 iteraciones; asigna las horas disponibles según tasa de fallas y volumen de respuestas. No promete mejora; esta se mide con simulacros posteriores.
- Calidad de preguntas: dificultad descriptiva = proporción de respuestas incorrectas, con mínimo configurable (20 por defecto). Discriminación no se calcula hasta definir y validar el método psicométrico.
- No se calcula probabilidad de ingreso ni brecha de meta sin puntajes oficiales verificables por carrera. La tabla de configuración admite fuente, vigencia y marca SIMULADO; no se precargan puntajes ficticios.
- No se insertan datos sintéticos ni se ejecutan seeders de demostración en producción.
- Los códigos visibles son seudónimos. Los dashboards por rol y las consultas OLAP registran usuario, rol, recurso y hash de IP en auditoría.
- La dimensión carrera genera versiones cuando detecta cambios en los atributos observados en el origen durante nuevas cargas. No reconstruye cambios históricos anteriores a la primera observación del DWH.
- La detección de similitudes compara respuestas a preguntas compartidas en intentos cercanos y genera exclusivamente alertas `para_revision`; nunca determina copia ni sanciona.
- El benchmark es exploratorio; para una comparación académica reproducible hay que repetir mediciones con hardware, carga, índices y caché controlados.
- Staging conserva el payload de los intentos leídos por corrida. Linaje registra campos fuente/destino y corrida. Los resúmenes diarios se recalculan desde los hechos.
- El modelo estrella original y el simulador no se reemplazan. Las tablas nuevas usan prefijo `dwh_` en la misma base.

## Pruebas
`php artisan test --filter=DwhAnalyticsRoutesTest`
`php artisan route:list --path=analitica -v`
`php artisan dwh:calidad --min-respuestas=20`
`php artisan dwh:similitudes`
`php artisan dwh:benchmark`

Revisar siempre el resultado de las alertas de similitud como una señal para revisión manual, no como prueba de conducta indebida.


## Configuración rápida
Desde `/analitica/admin`, el administrador puede elegir mediante desplegables: mínimo de respuestas para dificultad descriptiva (10, 20, 30 o 50), umbral verde (5, 10 o 15%), umbral amarillo (15, 20, 25 o 30%) y caída brusca (10, 15, 20, 25 o 30%). Los valores iniciales son 20, 10%, 20% y 20%. Los umbrales de semáforo se usan también para el indicador de riesgo docente; el porcentaje de caída se usa en el siguiente ETL. El comando `dwh:calidad` usa la configuración guardada si no se especifica `--min-respuestas`.

## Diccionario y auditoría
Consultar `DICCIONARIO_DATOS.md` para grano, medidas, mapeos, índices y límites. El linaje principal y los resúmenes se actualizan durante ETL. La no volatilidad estricta, el linaje exhaustivo y las correcciones versionadas de hechos requieren una política formal adicional.

## Mejoras de la iteración de cierre
- El panel docente presenta la sección y el tema en el mapa de calor, y muestra hasta tres temas con más fallas por alumno seudonimizado en riesgo.
- La evolución del alumno muestra una línea de puntajes con puntos rojos cuando el intento registra respuestas incorrectas.
- Los planes nuevos guardan 61 valores de convergencia (estado inicial + 60 iteraciones) y una comparación de la función objetivo PSO frente a una asignación voraz discreta por ganancia marginal. Se visualiza como información del algoritmo, no como evidencia de mejora académica.
- La métrica administrativa de alumnos con mejora compara el último plan de cada alumno con intentos posteriores frente al último intento anterior al plan. Es descriptiva y no causal.
- Los valores de configuración se administran mediante un formulario desplegable protegido para admin y se aplican a cálculos/ETL posteriores.
- El administrador puede registrar puntajes referenciales por carrera desde un desplegable de carreras existentes en el DWH, con fuente, vigencia y marca `SIMULADO`. El alumno compara su último puntaje con el valor vigente de su carrera. No se calcula probabilidad de ingreso.
