# Extensión analítica DWH CNI

## Instalación
Aplicar exclusivamente la migración nueva:
`php artisan migrate --path=database/migrations/dwh/2026_11_29_000002_create_dwh_analytics_layer.php`

Comandos:
- `php artisan dwh:etl`: carga incremental, staging, detección de caída brusca, linaje y refresco de resúmenes diarios.
- `php artisan dwh:calidad --min-respuestas=20`: calcula dificultad descriptiva y registra controles de calidad.
- `php artisan dwh:similitudes`: genera alertas de patrones similares para revisión humana.
- `php artisan dwh:benchmark`: compara una consulta de conteo equivalente en OLTP y DWH y registra tiempos exploratorios.

## Rutas protegidas
- `/analitica/alumno`: solo estudiante autenticado; su propio rendimiento.
- `/analitica/alumno/plan`: POST, genera plan PSO con horas disponibles (1–60).
- `/analitica/docente`: solo docente; sección asignada y códigos seudonimizados.
- `/analitica/admin`: solo admin; ETL, calidad, auditoría y métricas.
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
