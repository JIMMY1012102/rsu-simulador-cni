# Diccionario de datos y gobierno del DWH CNI

## Convenciones
- Todas las tablas analíticas usan el prefijo \`dwh_\` y comparten la conexión MariaDB del simulador.
- Las llaves \`id\` son sustitutas del DWH. Los campos \`*_origen_id\` conservan la llave natural del sistema operacional para trazabilidad e idempotencia.
- Las fechas operativas se conservan como fecha/hora; \`dwh_dim_fecha\` permite agrupación calendario.
- No se insertan datos sintéticos en producción. Las tablas con \`es_simulado\` permiten identificar explícitamente datos de demostración si se habilitan en un entorno aislado.

## Grano de dimensiones
| Tabla | Grano | Origen / transformación |
|---|---|---|
| \`dwh_dim_fecha\` | Una fila por día calendario | Derivada de \`intentos.fecha_inicio\` y fechas de respuesta |
| \`dwh_dim_alumno\` | Una fila por usuario estudiante | \`usuarios.id\`; genera \`codigo_mascarado\`, no copia nombres |
| \`dwh_dim_carrera\` | Una fila por versión observada de carrera | \`carreras\` y \`areas_postulacion\`; SCD2 por vigencia |
| \`dwh_dim_seccion\` | Una fila por sección | \`secciones.id\` |
| \`dwh_dim_tema\` | Una fila por tema | \`temas\` + \`areas\`; conserva área y bloque |
| \`dwh_dim_pregunta\` | Una fila por pregunta | \`preguntas.id\`; tema, nivel y estado |
| \`dwh_dim_simulacro\` | Una fila por simulacro | \`simulacros.id\` |

## Grano de hechos
| Tabla | Grano | Medidas y claves |
|---|---|---|
| \`dwh_fact_intentos\` | Una fila por intento finalizado/enviado automáticamente | Puntaje, total de preguntas, correctas, incorrectas, blancos, duración; \`intento_origen_id\` único |
| \`dwh_fact_respuestas\` | Una fila por respuesta del intento | Puntaje obtenido, tiempo, resultado; \`respuesta_origen_id\` único |
| \`dwh_resumen_diario\` | Una fila por fecha + sección + tema | Respuestas y fallas agregadas; tabla de resumen recalculable desde hechos |

Medidas aditivas: conteos, correctas, incorrectas, blancos, puntaje obtenido y duración. Promedios, porcentajes, tasas y coeficientes son medidas derivadas/no aditivas y se recalculan a partir de sus numeradores y denominadores.

## Control, staging y gobierno
| Tabla | Grano / propósito |
|---|---|
| \`dwh_etl_runs\` | Una fila por ejecución del proceso ETL |
| \`dwh_etl_errors\` | Una fila por registro/regla rechazada o excepción |
| \`dwh_stg_intentos\` | Una fila por intento leído en una corrida; conserva payload y marca procesado |
| \`dwh_reportes_calidad\` | Una fila por regla evaluada en una ejecución del reporte |
| \`dwh_linaje\` | Una fila por mapeo de columna destino a tabla/columna fuente y regla |
| \`dwh_auditoria\` | Una fila por consulta/acción auditada |
| \`dwh_configuracion\` | Una fila por parámetro operativo; cambios restringidos al administrador |
| \`dwh_calidad_preguntas\` | Una fila por pregunta con muestra suficiente; dificultad descriptiva |
| \`dwh_eventos_estabilidad\` | Una fila por caída brusca detectada al cargar un intento nuevo |
| \`dwh_planes_estudio\` | Una fila por plan generado por alumno y algoritmo |
| \`dwh_plan_detalles\` | Una fila por tema incluido en un plan |
| \`dwh_alertas_similitud\` | Una fila por par de intentos que cumple umbrales; solo para revisión |
| \`dwh_benchmark_consultas\` | Una fila por medición y origen de consulta |

## Mapeo principal de linaje
| Destino | Fuente | Regla |
|---|---|---|
| \`dwh_fact_intentos.intento_origen_id\` | \`intentos.id\` | Identificador natural único |
| \`dwh_fact_intentos.fecha_id\` | \`intentos.fecha_inicio\` | Lookup/alta de día calendario |
| \`dwh_fact_intentos.puntaje\` | \`intentos.puntaje_total\` | Copia del puntaje calculado por el simulador |
| \`dwh_fact_intentos.alumno_id\` | \`usuarios.id\` | Lookup de dimensión seudonimizada |
| \`dwh_fact_respuestas.respuesta_origen_id\` | \`respuestas_estudiante.id\` | Identificador natural único |
| \`dwh_fact_respuestas.resultado\` | \`respuestas_estudiante.estado_respuesta\` | Conserva estado de respuesta |
| \`dwh_fact_respuestas.tema_id\` | \`preguntas.tema_id\` | Lookup a dimensión tema |

El reporte de calidad comprueba nulos críticos, dimensiones faltantes, hechos de respuesta sin intento, estados de respuesta no reconocidos y penalizaciones negativas incompatibles con el resultado. El linaje está instrumentado para los mapeos principales anteriores; no debe presentarse como linaje exhaustivo de cada columna. Los siguientes incrementos deben añadir los mapeos faltantes a medida que se incorporen transformaciones.

## Índices y claves de acceso
- Dimensiones: índices/únicos en identificadores de origen; carrera tiene índice compuesto por carrera y vigencia actual.
- Hechos: únicos por identificador natural de origen; índices por fecha/carrera/sección, alumno, simulacro, tema/sección/fecha y pregunta/resultado.
- Staging, ETL y auditoría: índices por corrida, fecha, recurso y claves de consulta.
- Las llaves sustitutas identifican filas dimensionales; las llaves naturales de origen nunca se usan como sustituto de las relaciones internas del DWH.

## No volatilidad y correcciones
Los hechos se insertan con \`insertOrIgnore\` y claves de origen únicas para evitar duplicados. La sincronización de dimensiones descriptivas puede actualizar atributos de catálogo. No se sobrescriben hechos cargados para reflejar correcciones operacionales; una política formal de rectificación/versionado de hechos debe definirse antes de afirmar no volatilidad estricta. Las tablas de resumen se recalculan desde los hechos y son derivadas, no la fuente histórica primaria.

## Configuración guiada
El administrador configura desde \`/analitica/admin\`:
- mínimo de respuestas válidas para dificultad descriptiva (10/20/30/50; predeterminado 20);
- límites de variación para semáforo (verde y amarillo);
- porcentaje mínimo de caída para registrar un evento.

Los cambios quedan en \`dwh_configuracion\` y se aplican a cálculos/corridas posteriores. La probabilidad de ingreso y comparación con meta no se habilitan hasta disponer de puntajes institucionales verificables, carrera y periodo de vigencia. El índice de discriminación queda desactivado hasta aprobar un método psicométrico.

## Límites conocidos
- La dimensión carrera solo conserva cambios observados por el DWH desde su primera carga; no reconstruye versiones previas no registradas.
- La discriminación psicométrica no se calcula.
- Las alertas de similitud no prueban copia.
- La comparación antes/después no atribuye causalidad al PSO.
- La mejora observada se calcula comparando el último plan de cada alumno con intentos posteriores respecto del último intento previo; no demuestra causalidad ni experimento controlado.
- El PSO guarda 61 puntos de convergencia (estado inicial + 60 iteraciones) y compara su función objetivo con una línea base voraz discreta por ganancia marginal. La puntuación de esa función objetivo no es un puntaje académico.
- La validez de la estabilidad y umbrales requiere aprobación académica/institucional.
