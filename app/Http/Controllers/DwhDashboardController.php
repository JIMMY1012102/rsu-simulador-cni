<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DwhDashboardController extends Controller
{
    public function __invoke()
    {
        $user = Auth::guard('web')->user();
        abort_unless($user && $user->activo && in_array($user->rol, ['admin', 'docente', 'estudiante'], true), 403);

        $alumnoId = $user->rol === 'estudiante'
            ? DB::table('dwh_dim_alumno')->where('usuario_origen_id', $user->id)->value('id')
            : null;
        $seccionId = $user->rol === 'docente'
            ? DB::table('dwh_dim_seccion')->where('seccion_origen_id', $user->seccion_id)->value('id')
            : null;

        $base = DB::table('dwh_fact_intentos as f')
            ->join('dwh_dim_alumno as a', 'a.id', '=', 'f.alumno_id');

        if ($user->rol === 'estudiante') {
            $base->where('a.usuario_origen_id', $user->id);
        } elseif ($user->rol === 'docente') {
            $base->where('f.seccion_id', $seccionId ?? -1);
        }

        $respuestasBase = DB::table('dwh_fact_respuestas as r')->whereIn('r.resultado', ['correcta', 'incorrecta', 'doble_marca']);
        if ($user->rol === 'estudiante') {
            $respuestasBase->where('r.alumno_id', $alumnoId ?? -1);
        } elseif ($user->rol === 'docente') {
            $respuestasBase->where('r.seccion_id', $seccionId ?? -1);
        }

        $kpis = [
            'intentos' => (clone $base)->count(),
            'promedio' => (clone $base)->avg('f.puntaje'),
            'alumnos' => (clone $base)->distinct()->count('f.alumno_id'),
            'respuestas' => (clone $respuestasBase)->count(),
        ];

        $evolucion = (clone $base)->join('dwh_dim_fecha as d', 'd.id', '=', 'f.fecha_id')
            ->selectRaw('d.fecha, AVG(f.puntaje) promedio, COUNT(*) intentos')
            ->groupBy('d.fecha')->orderByDesc('d.fecha')->limit(30)->get()->reverse()->values();

        $temas = DB::table('dwh_fact_respuestas as r')
            ->join('dwh_dim_tema as t', 't.id', '=', 'r.tema_id')
            ->whereIn('r.resultado', ['correcta', 'incorrecta'])
            ->when($user->rol === 'estudiante', fn ($q) => $q->where('r.alumno_id', $alumnoId ?? -1))
            ->when($user->rol === 'docente', fn ($q) => $q->where('r.seccion_id', $seccionId ?? -1))
            ->select('t.tema_nombre')->selectRaw('COUNT(*) respuestas')
            ->selectRaw("SUM(CASE WHEN r.resultado = 'incorrecta' THEN 1 ELSE 0 END) fallas")
            ->selectRaw("SUM(CASE WHEN r.resultado = 'incorrecta' AND r.puntaje_obtenido < 0 THEN ABS(r.puntaje_obtenido) ELSE 0 END) puntos_perdidos")
            ->groupBy('t.id', 't.tema_nombre')->orderByDesc('puntos_perdidos')->orderByDesc('fallas')->limit(8)->get();

        $etl = $user->rol === 'admin'
            ? DB::table('dwh_etl_runs')->orderByDesc('id')->limit(5)->get()
            : collect();

        DB::table('dwh_auditoria')->insert([
            'usuario_id' => $user->id,
            'rol' => $user->rol,
            'accion' => 'consulta_dashboard',
            'recurso' => '/analitica',
            'ip_hash' => hash('sha256', (string) request()->ip().config('app.key')),
            'consultado_en' => now(),
        ]);

        return view('dwh.dashboard', compact('user', 'kpis', 'evolucion', 'temas', 'etl'));
    }
}
