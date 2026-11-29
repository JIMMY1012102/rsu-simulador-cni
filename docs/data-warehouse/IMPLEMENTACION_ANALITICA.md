# Extensión analítica DWH CNI

## Instalación
Aplicar exclusivamente la migración nueva:
`php artisan migrate --path=database/migrations/dwh/2026_11_29_000002_create_dwh_analytics_layer.php`

Comandos:
- `php artisan dwh:etl`: carga incremental existente.
- `php artisan dwh:calidad`: calcula dificultad descriptiva con mínimo de 20 respuestas y registra controles de calidad.

## Rutas protegidas
- `/analitica/alumno`: solo estudiante autenticado; su propio rendimiento.
- `/analitica/alumno/plan`: POST, genera plan PSO con horas disponibles (1–60).
- `/analitica/docente`: solo docente; sección asignada y códigos seudonimizados.
- `/analitica/admin`: solo admin; ETL, calidad, auditoría y métricas.
- `/analitica/olap/{operacion}`: solo admin; drill-down, roll-up, slice, dice y pivot.

## Criterios y límites
- Estabilidad: coeficiente de variación de hasta 10% verde, hasta 20% amarillo y superior rojo; menos de tres intentos gris. Es una regla heurística configurable en una iteración futura, no una evaluación clínica ni predicción.
- PSO: heurística de partículas que distribuye las horas según tasa de fallas y volumen de respuestas. No promete mejora; la mejora se mide con simulacros posteriores.
- Calidad de preguntas: dificultad descriptiva = proporción de respuestas incorrectas, con mínimo 20 respuestas. Discriminación no se calcula hasta definir y validar el método psicométrico.
- No se calcula probabilidad de ingreso ni brecha de meta sin puntajes oficiales verificables por carrera. Configuración permite registrar fuente, vigencia y marcar datos SIMULADOS.
- No se insertan datos sintéticos ni se ejecutan seeders de demostración en producción.
- Los códigos visibles son seudónimos; la tabla de auditoría existente registra consultas al dashboard base. Acciones específicas de planes y reportes deben añadirse a la bitácora en la siguiente revisión.
- Las tablas de resumen y linaje quedan preparadas; su refresco automático completo requiere ampliar el ETL para poblarlas.
- SCD2 carrera requiere registrar los cambios de carrera en el origen; el esquema existente conserva vigencia pero no se inventa historial pasado.
- Detección de copias se mantiene como alerta de revisión, no acusación; requiere una definición institucional de similitud y ventana temporal.
- La comparación de tiempo transaccional/DWH debe ejecutarse en entorno controlado y guardar versión de consulta, volumen y hardware para que el benchmark sea reproducible.
