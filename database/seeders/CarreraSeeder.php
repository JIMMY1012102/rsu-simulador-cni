<?php

namespace Database\\Seeders;

use Illuminate\\Database\\Seeder;
use Illuminate\\Support\\Facades\\DB;
use RuntimeException;

class CarreraSeeder extends Seeder
{
    public function run(): void
    {
        // Catálogo general de escuelas profesionales UNMSM (sin duplicar sedes).
        $carreras = [
            'Ciencia de Materiales y Nanotecnología' => 'B',
            'Ciencias Biológicas' => 'B',
            'Computación Científica' => 'B',
            'Estadística' => 'B',
            'Física' => 'B',
            'Genética y Biotecnología' => 'B',
            'Geofísica' => 'B',
            'Investigación Operativa' => 'B',
            'Matemática' => 'B',
            'Microbiología y Parasitología' => 'B',
            'Química' => 'B',
            'Administración' => 'D',
            'Administración Marítima y Portuaria' => 'D',
            'Administración de Negocios Internacionales' => 'D',
            'Administración de Turismo' => 'D',
            'Administración de la Gastronomía' => 'D',
            'Auditoría Empresarial y del Sector Público' => 'D',
            'Contabilidad' => 'D',
            'Criminalística Financiera Forense' => 'D',
            'Economía' => 'D',
            'Economía Internacional' => 'D',
            'Economía Pública' => 'D',
            'Gestión Tributaria' => 'D',
            'Marketing' => 'D',
            'Presupuesto y Finanzas Públicas' => 'D',
            'Ciencias de los Alimentos' => 'A',
            'Enfermería' => 'A',
            'Farmacia y Bioquímica' => 'A',
            'Laboratorio Clínico y Anatomía Patológica' => 'A',
            'Medicina Humana' => 'A',
            'Medicina Veterinaria' => 'A',
            'Nutrición' => 'A',
            'Obstetricia' => 'A',
            'Odontología' => 'A',
            'Psicología' => 'A',
            'Psicología Organizacional y de la Gestión Humana' => 'A',
            'Radiología' => 'A',
            'Terapia Física y Rehabilitación' => 'A',
            'Terapia Ocupacional' => 'A',
            'Toxicología' => 'A',
            'Antropología' => 'E',
            'Arqueología' => 'E',
            'Arte' => 'E',
            'Bibliotecología y Ciencias de la Información' => 'E',
            'Ciencia Política' => 'E',
            'Comunicación Social' => 'E',
            'Conservación y Restauración' => 'E',
            'Danza' => 'E',
            'Derecho' => 'E',
            'Educación Física' => 'E',
            'Educación Inicial' => 'E',
            'Educación Primaria' => 'E',
            'Educación Secundaria' => 'E',
            'Filosofía' => 'E',
            'Geografía' => 'E',
            'Historia' => 'E',
            'Lenguas, Traducción e Interpretación' => 'E',
            'Lingüística' => 'E',
            'Literatura' => 'E',
            'Sociología' => 'E',
            'Trabajo Social' => 'E',
            'Arquitectura y Urbanismo' => 'C',
            'Ciencia de la Computación' => 'C',
            'Ingeniería del Agua y Tecnologías de Tratamiento' => 'C',
            'Ingeniería Agroindustrial' => 'C',
            'Ingeniería Ambiental' => 'C',
            'Ingeniería Biomédica' => 'C',
            'Ingeniería Civil' => 'C',
            'Ingeniería Electrónica' => 'C',
            'Ingeniería Eléctrica' => 'C',
            'Ingeniería Geográfica' => 'C',
            'Ingeniería Geológica' => 'C',
            'Ingeniería Industrial' => 'C',
            'Ingeniería Logística y Cadena de Suministro Digital' => 'C',
            'Ingeniería Mecatrónica' => 'C',
            'Ingeniería Mecánica de Fluidos' => 'C',
            'Ingeniería Metalúrgica' => 'C',
            'Ingeniería Nuclear' => 'C',
            'Ingeniería Química' => 'C',
            'Ingeniería Textil y Confecciones' => 'C',
            'Ingeniería de Inteligencia Artificial' => 'C',
            'Ingeniería de Minas' => 'C',
            'Ingeniería de Seguridad y Salud en el Trabajo' => 'C',
            'Ingeniería de Sistemas' => 'C',
            'Ingeniería de Software' => 'C',
            'Ingeniería de Telecomunicaciones' => 'C',
            'Ingeniería de Transportes y Sistemas Ferroviarios' => 'C',
        ];

        foreach ($carreras as $nombre => $codigoArea) {
            $areaId = DB::table('areas_postulacion')->where('codigo', $codigoArea)
                ->where('activo', true)->value('id');

            if (! $areaId) {
                throw new RuntimeException("Falta el área {$codigoArea}; ejecutar primero AreaPostulacionSeeder.");
            }

            $existente = DB::table('carreras')->where('nombre', $nombre)->first();
            if ($existente && (int) $existente->area_postulacion_id !== (int) $areaId) {
                throw new RuntimeException(
                    "La carrera {$nombre} ya pertenece a otra área. Requiere migración controlada."
                );
            }

            DB::table('carreras')->updateOrInsert(
                ['nombre' => $nombre],
                ['area_postulacion_id' => $areaId, 'activo' => true,
                 'created_at' => $existente->created_at ?? now(), 'updated_at' => now()]
            );
        }
    }
}
