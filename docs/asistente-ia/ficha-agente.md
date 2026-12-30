# Ficha de los asistentes con IA

## Asistente del estudiante

| Campo | Definición |
|---|---|
| Identidad | Laravel envía rol e ID desde la sesión autenticada; Gemini no elige identidad. |
| Herramientas MCP | Cuatro herramientas de solo lectura: resultados, rendimiento, progreso y banco académico. |
| Datos propios | Solo intentos y respuestas del usuario autenticado. |
| Catálogo académico | Solo asignaturas vinculadas a simulacros asociados al área de postulación/carrera del estudiante. |
| Preguntas | Solo preguntas activas, temas activos y áreas activas. |
| Soluciones | No se incluyen por defecto. Solo se consultan cuando el estudiante pide explicación o revisión. |
| Seguridad SQL | SELECT exclusivamente, parámetros enlazados y LIMIT en cada consulta. Sin SELECT *, INSERT, UPDATE, DELETE, DDL ni herramientas de escritura. |
| Respuesta | Español, máximo cuatro líneas, sin cifras ni fechas inventadas. |
| Memoria | Contexto conversacional temporal por sesión y usuario; no es memoria persistente. |

### Herramientas del estudiante

1. `consultar_mis_resultados(limite)`: últimos intentos calificados propios, con puntaje y desglose.
2. `consultar_mi_rendimiento()`: promedios por asignatura y cantidades de respuestas.
3. `consultar_mi_progreso(limite)`: temas de su área, preguntas disponibles/respondidas y aciertos.
4. `consultar_banco_academico(tema, nivel, buscar, incluir_solucion, limite)`: preguntas y alternativas; la solución y clave se omiten salvo solicitud de explicación.

## Configuración de modelos Gemini

- `MODELO`: modelo principal. Si no se define, se usa `gemini-3.5-flash-lite`.
- `MODELOS_RESPALDO`: lista opcional separada por comas y en orden de prioridad. Valor predeterminado: `gemini-3.6-flash,gemini-3.5-flash`.
- `MODELO_FALLBACK`: variable heredada de compatibilidad; se usa como único respaldo cuando `MODELOS_RESPALDO` no está definido.
- El agente recorre los modelos en orden solo ante errores transitorios HTTP 429, 500, 502, 503 o 504. Los demás errores se propagan sin probar otros modelos.
- La misma configuración, historial y declaraciones de herramientas MCP se conservan al cambiar de modelo, tanto en la respuesta inicial como después de cada llamada a una herramienta.

## Asistente del superadministrador

El Super_Admin dispone de herramientas MCP de supervisión y diagnóstico, todas de solo lectura:

- Panel ejecutivo y actividad: `panel_superadmin`, `actividad_plataforma`, `intentos_atrapados`.
- Cuentas y acompañamiento: `buscar_usuarios`, `ficha_estudiante`, `estudiantes_sin_actividad`, `estudiantes_en_riesgo`, `resumen_docentes`.
- Rendimiento: `rendimiento_por_asignatura`, `rendimiento_por_seccion`, `preguntas_mas_falladas`, `resumen_por_area_postulacion`.
- Banco y catálogo: `cobertura_catalogo_academico`, `auditar_banco_preguntas`.
- Simulacros: `simulacros_operativos`, `detalle_simulacro`, `simulacros_recientes`.
- Guía de procesos del panel: `guia_proceso` (contenido en `agente/guias_admin.json`).

El guard MCP verifica tanto el rol `admin` como que el ID autenticado corresponda a la cuenta única `Super_Admin`. No consulta contraseñas, hashes, tokens ni claves API. Para el inventario de parámetros y preguntas de uso, consulta `agente/GUIA-SUPERADMIN.md`. Las operaciones de escritura continúan exclusivamente en el panel Laravel `/administracion`, salvo el registro de 1 a 7 alumnos por mensaje, que el agente solo propone y Laravel ejecuta cuando el administrador pulsa Confirmar en el chat.

## Asistente docente

| Responsable | Rol |
|---|---|
| Nía | Elaboración del asistente Davis (integración con Gemini, instrucciones y diseño del chat). |
| Jimmy | Administración del servidor Oracle: despliegue y configuración de `GEMINI_API_KEY`. |

Davis está integrado en el panel Laravel del docente (`/docente`) y llama directamente a Gemini. La sesión autenticada fija la identidad y la sección; el servicio envía totales, promedios y resultados agregados por área, sin nombres ni contraseñas. Si faltan datos, debe indicar esa limitación y ofrecer orientación pedagógica general.

El dataset `DEMO FICTICIO - Muestra de resultados docentes` se carga explícitamente con `DocenteResultadosDemoSeeder`; no se ejecuta desde `DatabaseSeeder`. En ambientes no locales requiere una bandera explícita y el nombre exacto de una base demo. No lo cargues en una base con resultados reales.
## Límites y controles

- Laravel autentica y envía `rol`, `usuario_id` y `sesion`; el cliente web no elige el usuario consultado.
- El servidor MCP fija rol e ID mediante variables de entorno del proceso.
- El usuario SQL de agente debe permanecer de solo lectura en MariaDB.
- El modelo no recibe contraseña, remember token ni datos de autenticación.
- Las herramientas limitan resultados y parametrizan los valores recibidos.


## Voz (dictado y lectura)
- 🎤 **Dictar:** convierte la voz en texto dentro del campo; no envía solo, el usuario revisa y pulsa Enviar. Usa la API de reconocimiento del navegador (Chrome y Edge; en Firefox el botón no aparece). Requiere HTTPS y permiso de micrófono. En Chrome el audio se procesa en servidores de Google.
- 🔊 **Escuchar:** lee en voz alta cada respuesta del asistente con la síntesis de voz del navegador; un segundo clic la detiene.
- Sin costo ni cuota de Gemini: no hay procesamiento de audio en el servidor.
