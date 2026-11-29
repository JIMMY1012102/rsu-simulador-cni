<?php

namespace App\Http\Controllers;

use App\Services\Dwh\AnalyticsService;
use App\Services\Dwh\DwhConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DwhAnalyticsController extends Controller
{
    public function alumno(AnalyticsService $analytics)
    {
        $user = Auth::user();
        abort_unless($user && $user->rol === 'estudiante' && $user->activo, 403);
        $alumno = DB::table('dwh_dim_alumno')->where('usuario_origen_id', $user->id)->first();
        abort_unless($alumno, 404, 'Ejecuta el ETL para sincronizar tu dimensión.');
        $estabilidad = $analytics->estabilidad((int) $user->id);
        $temas = $analytics->temasDebiles((int) $alumno->id);
        $evolucion = DB::table('dwh_fact_intentos')->where('alumno_id', $alumno->id)->orderBy('fecha_fin')->get(['fecha_fin','puntaje','incorrectas']);
        $planes = DB::table('dwh_planes_estudio')->where('usuario_origen_id', $user->id)->orderByDesc('id')->limit(5)->get();
        $planes->each(function ($plan) {
            $plan->parametros_decodificados = json_decode($plan->parametros ?? '{}', true) ?: [];
            $plan->detalles = DB::table('dwh_plan_detalles as d')->join('dwh_dim_tema as t', 't.id', '=', 'd.tema_id')->where('d.plan_id', $plan->id)->get(['t.tema_nombre','d.horas_asignadas','d.tasa_falla_base']);
        });
        $carreraOrigen = DB::table('dwh_fact_intentos as f')->join('dwh_dim_carrera as c', 'c.id', '=', 'f.carrera_id')
            ->where('f.alumno_id', $alumno->id)->whereNotNull('f.carrera_id')
            ->orderByDesc('f.fecha_fin')->value('c.carrera_origen_id');

        // Solo comparar intentos cuya configuración reproduce la escala de referencia UNMSM.
        $intentoComparable = $carreraOrigen ? DB::table('dwh_fact_intentos as f')
            ->join('dwh_dim_carrera as c', 'c.id', '=', 'f.carrera_id')
            ->join('dwh_dim_simulacro as s', 's.id', '=', 'f.simulacro_id')
            ->where('f.alumno_id', $alumno->id)
            ->where('c.carrera_origen_id', $carreraOrigen)
            ->where('f.tipo', 'simulacro')
            ->where('s.total_preguntas', \App\Services\Dwh\AdmissionScoreComparator::TOTAL_PREGUNTAS)
            ->where('s.puntaje_correcta', \App\Services\Dwh\AdmissionScoreComparator::PUNTAJE_CORRECTA)
            ->where('s.puntaje_incorrecta', \App\Services\Dwh\AdmissionScoreComparator::PUNTAJE_INCORRECTA)
            ->where('s.puntaje_blanco', \App\Services\Dwh\AdmissionScoreComparator::PUNTAJE_BLANCO)
            ->whereNotNull('f.puntaje')->orderByDesc('f.fecha_fin')
            ->first(['f.puntaje', 'f.fecha_fin']) : null;

        $ultimoPuntaje = $intentoComparable?->puntaje;
        $fechaPuntajeComparable = $intentoComparable?->fecha_fin;
        $hayIntentosCarrera = $carreraOrigen ? DB::table('dwh_fact_intentos as f')
            ->join('dwh_dim_carrera as c', 'c.id', '=', 'f.carrera_id')
            ->where('f.alumno_id', $alumno->id)->where('c.carrera_origen_id', $carreraOrigen)
            ->whereNotNull('f.puntaje')->exists() : false;

        $meta = $carreraOrigen ? DB::table('dwh_config_puntajes_ingreso')->where('carrera_origen_id', $carreraOrigen)->where('activo', true)
            ->where(fn ($q) => $q->whereNull('vigente_desde')->orWhereDate('vigente_desde', '<=', today()))
            ->where(fn ($q) => $q->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', today()))
            ->orderByDesc('proceso_admision')->get() : collect();

        $comparador = app(\App\Services\Dwh\AdmissionScoreComparator::class);
        $meta->each(function ($referencia) use ($ultimoPuntaje, $comparador) {
            $resultado = $comparador->comparar(
                $ultimoPuntaje !== null ? (float) $ultimoPuntaje : null,
                (float) ($referencia->puntaje_minimo ?? $referencia->puntaje_referencial),
                $referencia->puntaje_maximo !== null ? (float) $referencia->puntaje_maximo : null
            );
            $referencia->estado_comparacion = $resultado['estado'];
            $referencia->brecha = $resultado['brecha'];
            $referencia->exceso = $resultado['exceso'];
        });

        $this->auditar($user, '/analitica/alumno');
        return view('dwh.alumno', compact(
            'user', 'estabilidad', 'temas', 'evolucion', 'planes', 'meta',
            'ultimoPuntaje', 'fechaPuntajeComparable', 'hayIntentosCarrera'
        ));
    }

    public function generarPlan(Request $request, AnalyticsService $analytics)
    {
        $user = Auth::user();
        abort_unless($user && $user->rol === 'estudiante' && $user->activo, 403);
        $data = $request->validate(['horas_disponibles' => ['required','integer','min:1','max:60']]);
        try {
            $id = $analytics->generarPlan((int) $user->id, (int) $data['horas_disponibles']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['plan' => $e->getMessage()]);
        }
        $this->auditar($user, '/analitica/alumno/plan');
        return redirect()->route('dwh.alumno')->with('status', 'Plan '.$id.' generado con PSO.');
    }

    public function docente(AnalyticsService $analytics, DwhConfiguration $configuration)
    {
        $user = Auth::user();
        abort_unless($user && $user->rol === 'docente' && $user->activo, 403);
        $seccion = DB::table('dwh_dim_seccion')->where('seccion_origen_id', $user->seccion_id)->value('id');
        $umbralVerde = $configuration->get('estabilidad_cv_verde');
        $umbralAmarillo = max($umbralVerde, $configuration->get('estabilidad_cv_amarillo'));

        // La población docente se limita a simulacros de su sección.
        $alumnos = DB::table('dwh_fact_intentos as f')
            ->join('dwh_dim_alumno as a', 'a.id', '=', 'f.alumno_id')
            ->where('f.seccion_id', $seccion ?? -1)
            ->where('f.tipo', 'simulacro')
            ->select('a.id', 'a.usuario_origen_id', 'a.codigo_mascarado')
            ->groupBy('a.id', 'a.usuario_origen_id', 'a.codigo_mascarado')
            ->get()
            ->map(function ($a) use ($analytics, $seccion) {
                // Reutiliza la misma escala, CV y umbrales del semáforo del alumno.
                $estabilidad = $analytics->estabilidad((int) $a->usuario_origen_id, $seccion);
                $a->simulacros = $estabilidad['simulacros'];
                $a->promedio = $estabilidad['promedio'];
                $a->variacion = $estabilidad['variacion'];
                $a->riesgo = $estabilidad['semaforo'];

                // No mezcla respuestas de otras secciones del mismo alumno.
                $a->temas_riesgo = DB::table('dwh_fact_respuestas as r')
                    ->join('dwh_dim_tema as t', 't.id', '=', 'r.tema_id')
                    ->where('r.alumno_id', $a->id)
                    ->where('r.seccion_id', $seccion ?? -1)
                    ->where('r.resultado', 'incorrecta')
                    ->select('t.tema_nombre')
                    ->selectRaw('COUNT(*) as fallas')
                    ->groupBy('t.id', 't.tema_nombre')
                    ->selectRaw("SUM(CASE WHEN r.resultado = 'incorrecta' AND r.puntaje_obtenido < 0 THEN ABS(r.puntaje_obtenido) ELSE 0 END) as puntos_perdidos")
                    ->orderByDesc('puntos_perdidos')
                    ->orderByDesc('fallas')
                    ->limit(3)
                    ->pluck('t.tema_nombre')
                    ->implode(', ');

                return $a;
            });
        // Matriz tema × salón: una fila por salón y una columna por tema.
        // El docente solo consulta su sección asignada; no se mezclan otras aulas.
        $calorDetalle = DB::table('dwh_fact_respuestas as r')
            ->join('dwh_dim_tema as t', 't.id', '=', 'r.tema_id')
            ->join('dwh_dim_seccion as s', 's.id', '=', 'r.seccion_id')
            ->where('r.seccion_id', $seccion ?? -1)
            ->whereIn('r.resultado', ['correcta', 'incorrecta'])
            ->select('s.seccion_nombre', 't.tema_nombre')
            ->selectRaw("SUM(CASE WHEN r.resultado = 'incorrecta' THEN 1 ELSE 0 END) as fallas")
            ->selectRaw('COUNT(*) as respuestas')
            ->selectRaw("SUM(CASE WHEN r.resultado = 'incorrecta' AND r.puntaje_obtenido < 0 THEN ABS(r.puntaje_obtenido) ELSE 0 END) as puntos_perdidos")
            ->groupBy('s.seccion_nombre', 't.tema_nombre')
            ->orderBy('s.seccion_nombre')
            ->orderBy('t.tema_nombre')
            ->get();

        $temasCalor = $calorDetalle->pluck('tema_nombre')->unique()->values();
        $calor = $calorDetalle->groupBy('seccion_nombre')->map(function ($celdas, $salon) {
            $porTema = [];
            foreach ($celdas as $celda) {
                $porTema[$celda->tema_nombre] = [
                    'fallas' => (int) $celda->fallas,
                    'respuestas' => (int) $celda->respuestas,
                    'puntos_perdidos' => (float) $celda->puntos_perdidos,
                    'tasa' => $celda->respuestas > 0 ? round(($celda->fallas / $celda->respuestas) * 100, 1) : 0,
                ];
            }
            return ['salon' => $salon, 'temas' => $porTema];
        })->values();
        $minimoCalidad = $configuration->get('calidad_min_respuestas');
        $calidad = DB::table('dwh_calidad_preguntas as q')->join('dwh_dim_pregunta as p','p.id','=','q.pregunta_id')
            ->where('q.respuestas_validas','>=',$minimoCalidad)->select('p.pregunta_origen_id','q.respuestas_validas','q.indice_dificultad','q.indice_discriminacion','q.interpretacion')->limit(100)->get();
        $this->auditar($user, '/analitica/docente');
        return view('dwh.docente', compact('user','alumnos','calor','temasCalor','calidad','umbralVerde','umbralAmarillo','minimoCalidad'));
    }

    public function administrador(Request $request, AnalyticsService $analytics, DwhConfiguration $configuration)
    {
        $seccion = $request->route('seccion') ?: 'resumen';
        abort_unless(in_array($seccion, ['resumen', 'modelo', 'etl', 'calidad', 'estabilidad', 'auditoria', 'configuracion'], true), 404);
        $user = Auth::user();
        abort_unless($user && $user->rol === 'admin' && $user->activo, 403);
        $calidad = $analytics->reporteCalidad(false);
        $etl = DB::table('dwh_etl_runs')->orderByDesc('id')->limit(10)->get();
        $etlErrores = DB::table('dwh_etl_errors')->orderByDesc('id')->limit(20)->get();
        $linaje = DB::table('dwh_linaje')->orderByDesc('id')->limit(20)->get();
        $benchmark = DB::table('dwh_benchmark_consultas')->orderByDesc('medido_en')->limit(20)->get();
        $auditoria = DB::table('dwh_auditoria')->orderByDesc('consultado_en')->limit(50)->get();
        $config = $configuration->all();
        $carreras = DB::table('dwh_dim_carrera')->where('es_actual', true)->orderBy('carrera_nombre')->get(['carrera_origen_id', 'carrera_nombre']);
        $puntajesIngreso = DB::table('dwh_config_puntajes_ingreso')->where('activo', true)->orderBy('carrera_nombre')->get();
        $similitudes = DB::table('dwh_alertas_similitud')->orderByDesc('detectado_en')->limit(50)->get();
        $this->auditar($user, '/analitica/admin');
        return view('dwh.admin', compact('user','seccion','calidad','etl','etlErrores','linaje','benchmark','auditoria','config','carreras','puntajesIngreso','similitudes'));
    }


    public function guardarConfiguracion(Request $request, DwhConfiguration $configuration)
    {
        $user = Auth::user();
        abort_unless($user && $user->rol === 'admin' && $user->activo, 403);

        $data = $request->validate([
            'calidad_min_respuestas' => ['required', 'integer', 'in:10,20,30,50'],
            'estabilidad_cv_verde' => ['required', 'integer', 'in:5,10,15'],
            'estabilidad_cv_amarillo' => ['required', 'integer', 'in:15,20,25,30'],
            'caida_brusca_pct' => ['required', 'integer', 'in:10,15,20,25,30'],
        ]);

        if ((int) $data['estabilidad_cv_amarillo'] < (int) $data['estabilidad_cv_verde']) {
            return back()->withErrors(['estabilidad_cv_amarillo' => 'El umbral amarillo debe ser igual o mayor que el verde.'])->withInput();
        }

        $configuration->save($data, (int) $user->id);
        $this->auditar($user, '/analitica/admin/configuracion');

        return redirect()->route('dwh.admin')->with('status', 'Configuración analítica guardada correctamente.');
    }


    public function guardarPuntajeIngreso(Request $request)
    {
        $user = Auth::user();
        abort_unless($user && $user->rol === 'admin' && $user->activo, 403);

        $data = $request->validate([
            'carrera_origen_id' => ['required', 'integer', 'exists:dwh_dim_carrera,carrera_origen_id'],
            'proceso_admision' => ['required', 'regex:/^\d{4}-(I|II)$/'],
            'puntaje_minimo' => ['required', 'numeric', 'min:0', 'max:100000'],
            'puntaje_maximo' => ['required', 'numeric', 'gte:puntaje_minimo', 'max:100000'],
            'fuente' => ['required', 'string', 'max:255'],
            'vigente_desde' => ['nullable', 'date'],
            'vigente_hasta' => ['nullable', 'date', 'after_or_equal:vigente_desde'],
            'es_simulado' => ['nullable', 'boolean'],
        ]);

        $carrera = DB::table('dwh_dim_carrera')->where('carrera_origen_id', $data['carrera_origen_id'])
            ->where('es_actual', true)->first();
        abort_unless($carrera, 422, 'La carrera seleccionada no tiene una versión actual en el DWH.');

        DB::table('dwh_config_puntajes_ingreso')->updateOrInsert(
            [
                'carrera_origen_id' => $data['carrera_origen_id'],
                'proceso_admision' => $data['proceso_admision'],
                'tipo_referencia' => 'rango_min_max',
                'vigente_desde' => $data['vigente_desde'] ?? null,
            ],
            [
                'carrera_nombre' => $carrera->carrera_nombre,
                'puntaje_referencial' => $data['puntaje_minimo'],
                'puntaje_minimo' => $data['puntaje_minimo'],
                'puntaje_maximo' => $data['puntaje_maximo'],
                'fuente' => $data['fuente'],
                'vigente_hasta' => $data['vigente_hasta'] ?? null,
                'es_simulado' => $request->boolean('es_simulado'),
                'activo' => true,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $this->auditar($user, '/analitica/admin/puntajes-ingreso');
        return redirect()->route('dwh.admin')->with('status', 'Puntaje de referencia guardado para el proceso de admisión indicado.');
    }

    public function olap(string $operacion, AnalyticsService $analytics)
    {
        abort_unless(Auth::user()?->rol === 'admin' && Auth::user()?->activo, 403);
        abort_unless(in_array($operacion, ['drill-down','roll-up','slice','dice','pivot'], true), 404);
        $resultado = $analytics->olap($operacion);
        $this->auditar(Auth::user(), '/analitica/olap/'.$operacion);
        return view('dwh.olap', compact('operacion','resultado'));
    }
    private function auditar($user, string $recurso): void
    {
        DB::table('dwh_auditoria')->insert([
            'usuario_id' => $user->id,
            'rol' => $user->rol,
            'accion' => 'consulta_analitica',
            'recurso' => $recurso,
            'ip_hash' => hash('sha256', (string) request()->ip().config('app.key')),
            'consultado_en' => now(),
        ]);
    }
}
