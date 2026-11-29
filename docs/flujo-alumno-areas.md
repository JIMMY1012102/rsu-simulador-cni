# Flujo personalizado del alumno: primera selección de área → panel → examen → resultados

**Estado de entrega:** integrado al código, apagado por defecto mediante `CNI_ALUMNO_AREAS_ENABLED=false` hasta auditar y migrar la base del equipo.

**Cambio solicitado:** seleccionar **una de cinco áreas y una carrera de esa área** durante el primer ingreso. Mostrar cinco tarjetas verticales con un desplegable de carreras filtrado por área y adaptarlas a tablet/móvil. Los exámenes continúan autorizándose por área; la carrera identifica el perfil del alumno para la comparación analítica.

## Flujo implementado
1. `POST /login` verifica el rol. Para estudiante sin `usuarios.area_postulacion_id` ni `carrera_id`, redirige a `GET /alumno/elegir-area`. Docentes y administradores conservan el acceso propio.
2. La pantalla de bienvenida presenta cinco tarjetas altas (A–E), cada una con un desplegable de sus carreras activas. `POST /alumno/elegir-area` valida que la carrera pertenezca al área seleccionada y guarda conjuntamente `usuarios.area_postulacion_id` y `usuarios.carrera_id`, **no solo en sesión**.
3. El alumno es redirigido inmediatamente a `GET /alumno/panel`, con nombre y área seleccionada, un botón visible «Dar examen simulador» y una lista de exámenes disponibles.
4. El botón lleva a los exámenes del área. «Iniciar examen» crea o reanuda un intento con la sesión web, y abre la pantalla Livewire del simulador; terminarlo abre la vista de resultados.
5. En sesiones futuras vuelve directamente al mismo panel. La elección no puede cambiarse desde el formulario de primer ingreso.
6. En cuentas nuevas, la carrera se registra junto con el área durante el primer ingreso. Las cuentas antiguas que ya tienen área pero no carrera pueden completarla desde el panel; esta selección no altera sus intentos históricos. Las cuentas antiguas con solo `carrera_id` siguen pudiendo obtener su área de esa relación.

## Datos y compatibilidad
- Migración nueva: `database/migrations/2026_10_22_000001_add_area_postulacion_id_to_usuarios_table.php`, nullable, FK a `areas_postulacion`.
- Los simulacros visibles deben estar vinculados explícitamente al área del alumno mediante `area_postulacion_simulacro`.
- Cada examen puede tener distintas cuotas por asignatura en `simulacro_area`, con banco suficiente. Si no hay exámenes publicados, el panel informa de ello y no inventa preguntas.
- `IntentoService` usa `area_postulacion_id` o, por compatibilidad histórica, el área obtenida de `carrera_id`. Rechaza exámenes asociados a un área distinta.
- Los simulacros se filtran por área de postulación. La carrera queda guardada en el perfil y se copia a los nuevos intentos desde el servidor; el DWH la relaciona mediante `carrera_origen_id` para comparar el puntaje con el rango general de esa carrera, sin separar sedes.
- No se modificó el servidor ni se ejecutaron migraciones en ninguna base de datos externa.

## Catálogo A–E
A — Ciencias de la Salud; B — Ciencias Básicas; C — Ingenierías; D — Ciencias Económicas y de la Gestión; E — Humanidades y Ciencias Jurídicas y Sociales.

El catálogo previo de seeders usaba cuatro áreas y códigos incompatibles. **No aplicar seeders ni migraciones destructivas a una base poblada sin respaldo y plan de remapeo**. La nueva migración solo añade un campo; el seeder de áreas detiene el proceso ante conflicto.

## Colaboración y validación
- PR #18 apunta a `develop` y se mantiene en borrador. `main` y `develop` no se alteran automáticamente.
- PR #13 (perfil visual del alumno) continúa independiente; su diseño podrá incorporarse sin sustituir el panel de preparación basado en área.
- CI ejecuta `php artisan route:list`, `php artisan view:cache` y `php artisan test` con SQLite en memoria.
- Antes del merge: comprobar migración y recorrido en MariaDB de desarrollo, datos reales, asociación de cinco exámenes y revisión visual responsive.
