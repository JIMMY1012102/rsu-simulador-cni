<?php

namespace App\Services\Docente;

use App\Models\Usuario;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consultas de solo lectura para la sección del docente autenticado.
 * La sección se obtiene siempre del usuario, nunca de un parámetro de la URL.
 */
class ResultadosSeccionService
{
    public function resumen(Usuario $docente): array
    {
        $docente->loadMissing('seccion');
        $seccion = $docente->seccion;

        $vacio = [
            'docente' => $docente,
            'seccion' => $seccion,
            'totalEstudiantes' => 0,
            'totalEvaluaciones' => 0,
            'totalSimulacros' => 0,
            'promedioSeccion' => null,
        ];

        if (! $this->tieneSeccionActiva($docente)) {
            return $vacio;
        }

        $totalEstudiantes = $this->totalEstudiantes($docente);

        $estadisticas = $this->calificados($docente)
            ->selectRaw('COUNT(*) as total_evaluaciones')
            ->selectRaw('COUNT(DISTINCT i.simulacro_id) as total_simulacros')
            ->selectRaw('AVG(i.puntaje_total) as promedio')
            ->first();

        return [
            'docente' => $docente,
            'seccion' => $seccion,
            'totalEstudiantes' => $totalEstudiantes,
            'totalEvaluaciones' => (int) $estadisticas->total_evaluaciones,
            'totalSimulacros' => (int) $estadisticas->total_simulacros,
            'promedioSeccion' => $estadisticas->promedio === null
                ? null
                : round((float) $estadisticas->promedio, 2),
        ];
    }


    /**
     * Incluye alumnos sin exámenes y la última nota calificada de cada uno.
     * Usa una sola consulta reutilizable para los cuatro salones.
     */
    public function alumnos(Usuario $docente): Collection
    {
        if (! $this->tieneSeccionActiva($docente)) {
            return collect();
        }

        $ultimos = DB::table('intentos')
            ->select('usuario_id')
            ->selectRaw('MAX(id) as intento_id')
            ->where('tipo', 'simulacro')
            ->whereIn('estado', ['finalizado', 'enviado_auto'])
            ->whereNotNull('puntaje_total')
            ->groupBy('usuario_id');

        return DB::table('usuarios as u')
            ->leftJoinSub($ultimos, 'ultimos', function ($join) {
                $join->on('ultimos.usuario_id', '=', 'u.id');
            })
            ->leftJoin('intentos as i', 'i.id', '=', 'ultimos.intento_id')
            ->leftJoin('simulacros as s', 's.id', '=', 'i.simulacro_id')
            ->where('u.rol', 'estudiante')
            ->where('u.activo', true)
            ->where('u.seccion_id', $docente->seccion_id)
            ->select('u.id as estudiante_id', 'u.nombres', 'u.apellidos',
                's.nombre as simulacro', 'i.puntaje_total', 'i.fecha_inicio')
            ->orderBy('u.apellidos')->orderBy('u.nombres')->get();
    }

    public function resultados(Usuario $docente, int $limite = 50): Collection
    {
        if (! $this->tieneSeccionActiva($docente)) {
            return collect();
        }

        return $this->calificados($docente)
            ->select(
                'i.id as intento_id',
                'u.id as estudiante_id',
                'u.nombres',
                'u.apellidos',
                's.nombre as simulacro',
                'i.simulacro_id',
                'i.puntaje_total',
                'i.fecha_inicio',
                'i.estado'
            )
            ->orderByDesc('i.id')
            ->limit(max(1, min($limite, 200)))
            ->get();
    }

    public function tieneSeccionActiva(Usuario $docente): bool
    {
        $docente->loadMissing('seccion');

        return $docente->rol === 'docente'
            && (bool) $docente->activo
            && $docente->seccion_id !== null
            && $docente->seccion !== null
            && (bool) $docente->seccion->activo;
    }

    /** Cuenta estudiantes activos de la sección asignada al docente autenticado. */
    public function totalEstudiantes(Usuario $docente): int
    {
        if (! $this->tieneSeccionActiva($docente)) {
            return 0;
        }

        return (int) DB::table('usuarios')
            ->where('rol', 'estudiante')
            ->where('activo', true)
            ->where('seccion_id', $docente->seccion_id)
            ->count();
    }

    private function calificados(Usuario $docente): Builder
    {
        return DB::table('intentos as i')
            ->join('usuarios as u', 'i.usuario_id', '=', 'u.id')
            ->join('simulacros as s', 'i.simulacro_id', '=', 's.id')
            ->where('u.rol', 'estudiante')
            ->where('u.activo', true)
            ->where('u.seccion_id', $docente->seccion_id)
            ->where('i.tipo', 'simulacro')
            ->whereIn('i.estado', ['finalizado', 'enviado_auto'])
            ->whereNotNull('i.puntaje_total');
    }
}
