# Catálogo UNMSM y puntajes de admisión 2027-I

## Catálogo de carreras

`CarreraSeeder` contiene 87 carreras únicas, agrupadas en las cinco áreas ya existentes:

- A: Ciencias de la Salud (15)
- B: Ciencias Básicas (11)
- C: Ingenierías (26)
- D: Ciencias Económicas y de la Gestión (14)
- E: Humanidades y Ciencias Jurídicas y Sociales (21)

Las variantes con sede entre paréntesis se normalizaron a una sola carrera. Para los rangos de puntaje, cuando el material de origen separaba sedes, se consolidó el máximo mayor y el mínimo menor entre las variantes.

## Puntajes 2027-I

`DwhPuntajesAdmision2027ISeeder` contiene 87 rangos:

- `puntaje_minimo`: puntaje del último ingresante.
- `puntaje_maximo`: puntaje del primer ingresante.
- `proceso_admision`: `2027-I`.
- `tipo_referencia`: `rango_min_max`.

Los valores fueron transcritos de la tabla compartida por el usuario en la conversación. La URL pública o el padrón descargable no fue adjuntado, por lo que la referencia documental debe contrastarse antes de presentarla como verificación independiente. No se han estimado ni completado puntajes faltantes.

## Orden de carga en un entorno existente

No ejecutar `migrate:fresh`, `db:wipe` ni reiniciar la base. En el entorno objetivo:

1. Ejecutar las migraciones DWH pendientes (incluye los campos de proceso y los dos puntajes): `php artisan migrate --path=database/migrations/dwh`.
2. Cargar/actualizar el catálogo: `php artisan db:seed --class=CarreraSeeder`.
3. Sincronizar dimensiones: `php artisan dwh:etl`.
4. Cargar rangos 2027-I: `php artisan db:seed --class=DwhPuntajesAdmision2027ISeeder`.
5. Verificar 87 carreras y 87 rangos, y ejecutar las pruebas de la aplicación en un entorno de desarrollo/staging.

El seeder de puntajes no se agrega a `DatabaseSeeder` porque requiere que las carreras ya estén sincronizadas en `dwh_dim_carrera`. Ambos seeders usan operaciones idempotentes para poder repetirse sin duplicar registros.
