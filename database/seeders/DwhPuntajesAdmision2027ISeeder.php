<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DwhPuntajesAdmision2027ISeeder extends Seeder
{
    public function run(): void
    {
        // Datos transcritos de la tabla de puntajes 2027-I proporcionada por el usuario.
        // La fuente pública/URL debe adjuntarse para una verificación documental independiente.
        $fuente = 'Tabla de puntajes mínimos y máximos UNMSM 2027-I proporcionada por el usuario; pendiente de URL de verificación';

        $registros = [
            ['Ciencia de Materiales y Nanotecnología', 706.125, 950],
            ['Ciencias Biológicas', 950.125, 1213.75],
            ['Computación Científica', 785.875, 1062.5],
            ['Estadística', 820.5, 1208],
            ['Física', 747.875, 1081.125],
            ['Genética y Biotecnología', 1062.5, 1285.5],
            ['Geofísica', 703, 965.625],
            ['Investigación Operativa', 758.75, 1060.75],
            ['Matemática', 805.5, 1350.25],
            ['Microbiología y Parasitología', 836.875, 1041.375],
            ['Química', 810.125, 1090],
            ['Administración', 828.875, 1473.5],
            ['Administración Marítima y Portuaria', 1045.375, 1154.375],
            ['Administración de Negocios Internacionales', 999.125, 1429.625],
            ['Administración de Turismo', 751.375, 1239.5],
            ['Administración de la Gastronomía', 1005.75, 1151],
            ['Auditoría Empresarial y del Sector Público', 665.125, 1387.25],
            ['Contabilidad', 685, 1417.5],
            ['Criminalística Financiera Forense', 841.375, 1148.125],
            ['Economía', 1125.125, 1420.75],
            ['Economía Internacional', 1020.25, 1326.625],
            ['Economía Pública', 1011.5, 1497.5],
            ['Gestión Tributaria', 601.75, 1573.5],
            ['Marketing', 1024.125, 1303.25],
            ['Presupuesto y Finanzas Públicas', 684.5, 1257.625],
            ['Ciencias de los Alimentos', 903, 1084.125],
            ['Enfermería', 988.25, 1337.125],
            ['Farmacia y Bioquímica', 995.125, 1273.75],
            ['Laboratorio Clínico y Anatomía Patológica', 1058.5, 1235.5],
            ['Medicina Humana', 1404.5, 1776.75],
            ['Medicina Veterinaria', 1066.375, 1486.625],
            ['Nutrición', 960, 1446.75],
            ['Obstetricia', 979.125, 1381.625],
            ['Odontología', 1070.5, 1324],
            ['Psicología', 1070.625, 1304],
            ['Psicología Organizacional y de la Gestión Humana', 980.25, 1180],
            ['Radiología', 968.75, 1294.875],
            ['Terapia Física y Rehabilitación', 925.875, 1083.625],
            ['Terapia Ocupacional', 918.625, 1203.25],
            ['Toxicología', 934.375, 1056.625],
            ['Antropología', 936.875, 1170],
            ['Arqueología', 822.875, 1089],
            ['Arte', 764.625, 1379.375],
            ['Bibliotecología y Ciencias de la Información', 884.25, 1184.625],
            ['Ciencia Política', 1066.5, 1409.625],
            ['Comunicación Social', 1135, 1321.125],
            ['Conservación y Restauración', 762.75, 1144.625],
            ['Danza', 950.312, 1111.5],
            ['Derecho', 1168.125, 1446.75],
            ['Educación Física', 919.254, 1262.583],
            ['Educación Inicial', 901.5, 1165.625],
            ['Educación Primaria', 986.375, 1199.5],
            ['Educación Secundaria', 1028.25, 1296],
            ['Filosofía', 843.875, 1072.625],
            ['Geografía', 783.625, 1210.375],
            ['Historia', 952.875, 1151.75],
            ['Lenguas, Traducción e Interpretación', 1050.375, 1302.75],
            ['Lingüística', 801.875, 1246.125],
            ['Literatura', 1024.5, 1383.375],
            ['Sociología', 979.125, 1279.375],
            ['Trabajo Social', 910.625, 1152],
            ['Arquitectura y Urbanismo', 1164.125, 1282.75],
            ['Ciencia de la Computación', 910, 1174.375],
            ['Ingeniería del Agua y Tecnologías de Tratamiento', 901.5, 1054.5],
            ['Ingeniería Agroindustrial', 900, 1084.125],
            ['Ingeniería Ambiental', 979.125, 1092.75],
            ['Ingeniería Biomédica', 1164.125, 1336.375],
            ['Ingeniería Civil', 1182.375, 1485],
            ['Ingeniería Electrónica', 959.125, 1295.375],
            ['Ingeniería Eléctrica', 944.875, 1201.625],
            ['Ingeniería Geográfica', 906.625, 1207.875],
            ['Ingeniería Geológica', 1021.375, 1280.5],
            ['Ingeniería Industrial', 1025.375, 1403.875],
            ['Ingeniería Logística y Cadena de Suministro Digital', 914.625, 1125.25],
            ['Ingeniería Mecatrónica', 1047.625, 1306.125],
            ['Ingeniería Mecánica de Fluidos', 901.75, 1263.875],
            ['Ingeniería Metalúrgica', 907, 1092.75],
            ['Ingeniería Nuclear', 902.625, 1194.375],
            ['Ingeniería Química', 960.875, 1179.5],
            ['Ingeniería Textil y Confecciones', 930, 1305.625],
            ['Ingeniería de Inteligencia Artificial', 960.25, 1344.875],
            ['Ingeniería de Minas', 1028.25, 1271.875],
            ['Ingeniería de Seguridad y Salud en el Trabajo', 904.25, 1257.625],
            ['Ingeniería de Sistemas', 1104.75, 1590.625],
            ['Ingeniería de Software', 1097.875, 1417.625],
            ['Ingeniería de Telecomunicaciones', 902.625, 1234.875],
            ['Ingeniería de Transportes y Sistemas Ferroviarios', 903, 1063],
        ];

        foreach ($registros as [$nombre, $minimo, $maximo]) {
            $carreraId = DB::table('carreras')->where('nombre', $nombre)->value('id');
            if (! $carreraId) {
                throw new RuntimeException("No existe la carrera {$nombre}; ejecutar CarreraSeeder primero.");
            }

            $dimension = DB::table('dwh_dim_carrera')
                ->where('carrera_origen_id', $carreraId)
                ->where('es_actual', true)
                ->first();

            if (! $dimension) {
                throw new RuntimeException("La carrera {$nombre} aún no está sincronizada en DWH; ejecutar php artisan dwh:etl primero.");
            }

            DB::table('dwh_config_puntajes_ingreso')->updateOrInsert(
                [
                    'carrera_origen_id' => $carreraId,
                    'proceso_admision' => '2027-I',
                    'tipo_referencia' => 'rango_min_max',
                    'vigente_desde' => null,
                ],
                [
                    'carrera_nombre' => $nombre,
                    'puntaje_referencial' => $minimo,
                    'puntaje_minimo' => $minimo,
                    'puntaje_maximo' => $maximo,
                    'fuente' => $fuente,
                    'vigente_hasta' => null,
                    'es_simulado' => false,
                    'activo' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }

        $this->command?->info(count($registros).' rangos de puntaje UNMSM 2027-I cargados/actualizados.');
    }
}
