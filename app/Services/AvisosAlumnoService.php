<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Avisos de la campana del portal del alumno para exámenes sin terminar.
 */
class AvisosAlumnoService
{
    /** @return list<array{texto: string, detalle: string, enlace: string, tipo: string}> */
    public function para(Usuario $usuario): array
    {
        $avisos = [];
        $ahora = now();

        $enCurso = DB::table('intentos as i')
            ->leftJoin('simulacros as s', 's.id', '=', 'i.simulacro_id')
            ->where('i.usuario_id', $usuario->id)->where('i.estado', 'en_curso')
            ->where(fn ($q) => $q->whereNull('i.fecha_limite')->orWhere('i.fecha_limite', '>', $ahora))
            ->orderByDesc('i.id')
            ->get(['i.id', 'i.fecha_limite', 's.nombre']);

        foreach ($enCurso as $intento) {
            $avisos[] = [
                'tipo' => 'en_curso',
                'texto' => 'Tienes un examen sin terminar',
                'detalle' => ($intento->nombre ?? 'Práctica')
                    .($intento->fecha_limite ? ' · vence '.Carbon::parse($intento->fecha_limite)->diffForHumans() : ''),
                'enlace' => route('examen', $intento->id),
            ];
        }

        return $avisos;
    }
}
