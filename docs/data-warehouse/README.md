# Capa analítica CNI (DWH)

## Decisiones
- El DWH vive en la misma conexión MariaDB que el simulador y usa exclusivamente el prefijo `dwh_`.
- Las migraciones analíticas están aisladas en `database/migrations/dwh/`. Aplicarlas con `php artisan migrate --path=database/migrations/dwh`; no ejecutar `migrate:fresh` sobre una base compartida.
- Dashboard propio en Laravel: `/analitica`. Roles: estudiante (sus datos), docente (su sección) y admin (global y ETL).
- La fuente de rendimiento es `intentos` y `respuestas_estudiante` finalizados. No existe un catálogo institucional validado de puntajes mínimos por carrera; no se inventan umbrales ni probabilidades de admisión.
- El ETL no crea datos demo. Todo dato sintético futuro deberá rotularse explícitamente como SIMULADO y aislarse de datos reales.

## Grano y dimensiones
- `dwh_fact_intentos`: una fila por intento finalizado (clave de origen única `intento_origen_id`).
- `dwh_fact_respuestas`: una fila por respuesta registrada (clave única `respuesta_origen_id`).
- Dimensiones: fecha, alumno seudonimizado, carrera (con estructura preparada para versiones SCD2), sección, tema, pregunta y simulacro.
- Medidas aditivas: total de preguntas, correctas, incorrectas, blancos, puntaje, duración y puntaje por respuesta. Promedios y tasas se calculan en consulta.

## ETL
`php artisan dwh:etl` hace carga inicial/incremental idempotente, registra ejecución, duplicados, rechazos y errores. El Scheduler lo ejecuta cada hora. Se utiliza la misma base y no se alteran tablas operacionales.
Las dimensiones de catálogo se sincronizan y los hechos se insertan una sola vez por id de origen. La carga conserva versiones SCD2 cuando detecta cambios en nombre o área de una carrera durante una nueva corrida; no reconstruye cambios históricos anteriores a la primera observación del DWH.

## OLAP de ejemplo
- Slice: filtrar `dwh_dim_fecha.anio = 2026`.
- Dice: filtrar carrera + sección + rango de fechas.
- Drill-down: carrera → sección → tema con joins a hechos y dimensiones.
- Roll-up: agrupar por año/mes en `dwh_dim_fecha`.
- Pivot: intercambiar agrupación por sección y tema en la consulta agregada.

Ejemplo:
```sql
SELECT c.carrera_nombre, s.seccion_nombre, t.tema_nombre,
       COUNT(*) respuestas,
       SUM(r.resultado = 'incorrecta') fallas
FROM dwh_fact_respuestas r
JOIN dwh_dim_carrera c ON c.id = r.carrera_id
JOIN dwh_dim_seccion s ON s.id = r.seccion_id
JOIN dwh_dim_tema t ON t.id = r.tema_id
GROUP BY c.carrera_nombre, s.seccion_nombre, t.tema_nombre;
```

## Seguridad y límites
- El docente se restringe a la sección del usuario autenticado; el estudiante a su usuario de origen.
- Los identificadores visibles del alumno son seudónimos `Alumno 0001`, etc. No se copian nombres ni apellidos al DWH.
- La auditoría de acceso al dashboard almacena usuario/rol/acción/recurso e IP con hash.
- El ETL actual usa datos operacionales reales ya calificados; no es una fuente de puntajes de corte.
- Pendiente de validación/extensión: umbrales oficiales de ingreso y probabilidad calibrada, índice psicométrico de discriminación, comparación experimental controlada, linaje exhaustivo de cada columna, pruebas integrales contra MariaDB y revisión humana de alertas de similitud.


## Extensión por roles
La extensión agrega dashboards diferenciados:
- Estudiante: `/analitica/alumno`, estabilidad, temas débiles, evolución y plan PSO con horas elegidas.
- Docente: `/analitica/docente`, sección autenticada, seudónimos y resumen tema/sección.
- Administrador: `/analitica/admin`, ejecuciones ETL, controles de calidad, auditoría y OLAP.
- OLAP: `/analitica/olap/{drill-down|roll-up|slice|dice|pivot}`.

Instalación de la extensión:
`php artisan migrate --path=database/migrations/dwh/2026_11_29_000002_create_dwh_analytics_layer.php`

Comando de calidad:
`php artisan dwh:calidad --min-respuestas=20`

El plan PSO distribuye horas según tasa de fallas y volumen de respuestas. La mejora proyectada no se presenta como resultado garantizado; se medirá con intentos posteriores. La dificultad es la proporción de respuestas incorrectas. La discriminación psicométrica requiere una definición validada y queda sin calcular.

La zona staging, el refresco de resúmenes diarios y el registro de linaje principal están integrados en el ETL. El linaje cubre los mapeos principales, no todas las columnas; consultar `DICCIONARIO_DATOS.md`. La dimensión carrera conserva versiones observadas en cargas posteriores; no reconstruye cambios históricos anteriores al DWH.


## Configuración guiada del administrador
La ruta `/analitica/admin` incluye un instalador rápido desplegable para configurar el mínimo de respuestas por pregunta, los umbrales del semáforo y el porcentaje de caída brusca. Los valores se guardan en `dwh_configuracion` y afectan los siguientes cálculos/ETL. Valores iniciales: 20 respuestas, 10% verde, 20% amarillo y 20% de caída.

Instalación de configuración:
`php artisan migrate --path=database/migrations/dwh/2026_11_29_000003_create_dwh_configuration.php`

Diccionario de datos, grano, medidas, índices, linaje y límites:
`docs/data-warehouse/DICCIONARIO_DATOS.md`

No se habilitan probabilidades de ingreso sin puntajes institucionales verificables. No se calcula discriminación psicométrica sin método validado. La no volatilidad estricta y el linaje exhaustivo siguen siendo puntos de auditoría/documentación, no deben marcarse como completos.
