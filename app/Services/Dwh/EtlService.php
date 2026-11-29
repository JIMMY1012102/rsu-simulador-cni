<?php

namespace App\Services\Dwh;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class EtlService
{
    public function ejecutar(): array
    {
        $runId = DB::table('dwh_etl_runs')->insertGetId([
            'proceso' => 'cni_incremental', 'estado' => 'ejecutando',
            'iniciado_en' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $stats = ['leidos' => 0, 'cargados' => 0, 'duplicados' => 0, 'rechazados' => 0];

        try {
            DB::transaction(function () use ($runId, &$stats) {
                DB::table('usuarios')->where('rol', 'estudiante')->orderBy('id')->chunkById(300, function ($users) {
                    foreach ($users as $u) {
                        $section = $u->seccion_id ? DB::table('secciones')->where('id', $u->seccion_id)->first() : null;
                        DB::table('dwh_dim_alumno')->updateOrInsert(['usuario_origen_id' => $u->id], [
                            'codigo_mascarado' => 'Alumno '.str_pad((string) $u->id, 4, '0', STR_PAD_LEFT),
                            'seccion_origen_id' => $u->seccion_id,
                            'seccion_nombre' => $section ? $section->grado.' '.$section->nombre : null,
                            'activo' => (bool) $u->activo, 'updated_at' => now(), 'created_at' => now(),
                        ]);
                    }
                });
                DB::table('secciones')->orderBy('id')->get()->each(fn ($s) => DB::table('dwh_dim_seccion')->updateOrInsert(
                    ['seccion_origen_id' => $s->id], ['seccion_nombre' => $s->nombre, 'grado' => $s->grado]
                ));

                // Reasigna los hechos ya cargados a la sección vigente del alumno.
                // El ETL es idempotente: actualiza solo la dimensión de sección y no reinserta hechos.
                DB::table('dwh_fact_intentos as f')
                    ->join('dwh_dim_alumno as a', 'a.id', '=', 'f.alumno_id')
                    ->join('usuarios as u', 'u.id', '=', 'a.usuario_origen_id')
                    ->leftJoin('dwh_dim_seccion as s', 's.seccion_origen_id', '=', 'u.seccion_id')
                    ->whereRaw('NOT (f.seccion_id <=> s.id)')
                    ->update([
                        'f.seccion_id' => DB::raw('s.id'),
                        'f.updated_at' => now(),
                    ]);

                // Las respuestas heredan la sección del intento para mantener ambas tablas coherentes.
                DB::table('dwh_fact_respuestas as r')
                    ->join('dwh_fact_intentos as f', 'f.id', '=', 'r.intento_id')
                    ->whereRaw('NOT (r.seccion_id <=> f.seccion_id)')
                    ->update([
                        'r.seccion_id' => DB::raw('f.seccion_id'),
                        'r.updated_at' => now(),
                    ]);
                DB::table('temas as t')->leftJoin('areas as a', 'a.id', '=', 't.area_id')
                    ->select('t.id','t.nombre','t.area_id','a.nombre as area_nombre','a.bloque')->orderBy('t.id')->get()
                    ->each(fn ($t) => DB::table('dwh_dim_tema')->updateOrInsert(['tema_origen_id' => $t->id], [
                        'tema_nombre' => $t->nombre, 'area_origen_id' => $t->area_id,
                        'area_nombre' => $t->area_nombre, 'bloque' => $t->bloque,
                    ]));
                DB::table('preguntas')->orderBy('id')->get(['id','tema_id','nivel','activo'])->each(fn ($p) =>
                    DB::table('dwh_dim_pregunta')->updateOrInsert(['pregunta_origen_id' => $p->id], [
                        'tema_origen_id' => $p->tema_id, 'nivel' => $p->nivel, 'activa' => (bool) $p->activo,
                    ])
                );
                DB::table('simulacros')->orderBy('id')->get(['id','nombre','total_preguntas','puntaje_correcta','puntaje_incorrecta','puntaje_blanco'])->each(fn ($s) =>
                    DB::table('dwh_dim_simulacro')->updateOrInsert(['simulacro_origen_id' => $s->id], [
                        'simulacro_nombre' => $s->nombre, 'total_preguntas' => $s->total_preguntas,
                        'puntaje_correcta' => $s->puntaje_correcta,
                        'puntaje_incorrecta' => $s->puntaje_incorrecta,
                        'puntaje_blanco' => $s->puntaje_blanco,
                    ])
                );

                // Sincroniza el catálogo completo, aunque todavía no existan intentos asociados.
                // La versión inicial queda vigente desde la fecha de sincronización; los hechos históricos
                // pueden crear sus versiones anteriores mediante carrera().
                DB::table('carreras as c')
                    ->join('areas_postulacion as ap', 'ap.id', '=', 'c.area_postulacion_id')
                    ->where('c.activo', true)
                    ->select('c.id as carrera_id', 'c.nombre as carrera_nombre',
                        'c.area_postulacion_id', 'ap.nombre as area_postulacion_nombre')
                    ->orderBy('c.id')->get()
                    ->each(function ($career) {
                        $current = DB::table('dwh_dim_carrera')
                            ->where('carrera_origen_id', $career->carrera_id)
                            ->where('es_actual', true)->first();

                        if ($current
                            && $current->carrera_nombre === $career->carrera_nombre
                            && (int) $current->area_postulacion_origen_id === (int) $career->area_postulacion_id
                            && $current->area_postulacion_nombre === $career->area_postulacion_nombre) {
                            return;
                        }

                        $career->fecha_inicio = now()->toDateString();
                        $this->carrera($career);
                    });

                $stats['duplicados'] = DB::table('intentos as i')
                    ->whereIn('i.estado',['finalizado','enviado_auto'])->whereNotNull('i.fecha_fin')
                    ->whereExists(fn ($q) => $q->selectRaw('1')->from('dwh_fact_intentos as f')->whereColumn('f.intento_origen_id','i.id'))
                    ->count();
                // Los intentos ya presentes también fueron leídos y omitidos por idempotencia.
                $stats['leidos'] += $stats['duplicados'];
                $attempts = DB::table('intentos as i')->join('usuarios as u','u.id','=','i.usuario_id')
                    ->leftJoin('carreras as c','c.id','=','i.carrera_id')
                    ->leftJoin('areas_postulacion as ap','ap.id','=','c.area_postulacion_id')
                    ->whereIn('i.estado',['finalizado','enviado_auto'])->whereNotNull('i.fecha_fin')
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('dwh_fact_intentos as f')->whereColumn('f.intento_origen_id','i.id'))
                    ->select('i.*','u.seccion_id','c.nombre as carrera_nombre','c.area_postulacion_id','ap.nombre as area_postulacion_nombre')
                    ->orderBy('i.id')->get();

                foreach ($attempts as $i) {
                    $stats['leidos']++;
                    DB::table('dwh_stg_intentos')->updateOrInsert(
                        ['etl_run_id' => $runId, 'intento_origen_id' => $i->id],
                        ['payload' => json_encode($i), 'procesado' => false, 'staged_at' => now()]
                    );
                    if (!$i->fecha_inicio || !$i->usuario_id) {
                        $this->rechazar($runId, 'intentos', $i->id, 'campos_obligatorios', 'Intento sin fecha o alumno.');
                        $stats['rechazados']++; continue;
                    }
                    $dateId = $this->fecha($i->fecha_inicio);
                    $alumnoId = DB::table('dwh_dim_alumno')->where('usuario_origen_id',$i->usuario_id)->value('id');
                    $careerId = $this->carrera($i);
                    $sectionId = $i->seccion_id ? DB::table('dwh_dim_seccion')->where('seccion_origen_id',$i->seccion_id)->value('id') : null;
                    $simulacroId = $i->simulacro_id ? DB::table('dwh_dim_simulacro')->where('simulacro_origen_id',$i->simulacro_id)->value('id') : null;
                    $exists = DB::table('dwh_fact_intentos')->where('intento_origen_id',$i->id)->exists();
                    DB::table('dwh_fact_intentos')->insertOrIgnore([
                        'intento_origen_id'=>$i->id,'fecha_id'=>$dateId,'alumno_id'=>$alumnoId,
                        'carrera_id'=>$careerId,'seccion_id'=>$sectionId,'simulacro_id'=>$simulacroId,
                        'total_preguntas'=>$i->total_preguntas,'correctas'=>$i->correctas ?? 0,
                        'incorrectas'=>$i->incorrectas ?? 0,'en_blanco'=>(int)($i->en_blanco ?? 0)+(int)($i->doble_marca ?? 0),
                        'puntaje'=>$i->puntaje_total,'duracion_segundos'=>Carbon::parse($i->fecha_inicio)->diffInSeconds(Carbon::parse($i->fecha_fin)),
                        'tipo'=>$i->tipo,'fecha_inicio'=>$i->fecha_inicio,'fecha_fin'=>$i->fecha_fin,
                        'etl_run_id'=>$runId,'created_at'=>now(),'updated_at'=>now(),
                    ]);
                    $exists ? null : $stats['cargados']++;
                    $factIntentoId = DB::table('dwh_fact_intentos')->where('intento_origen_id', $i->id)->value('id');

                    DB::table('dwh_stg_intentos')->where('etl_run_id', $runId)
                        ->where('intento_origen_id', $i->id)->update(['procesado' => true]);

                    $answers = DB::table('respuestas_estudiante as re')->join('preguntas as p','p.id','=','re.pregunta_id')
                        ->join('temas as t','t.id','=','p.tema_id')->where('re.intento_id',$i->id)
                        ->select('re.*','p.tema_id','p.id as pid')->get();
                    foreach ($answers as $a) {
                        $stats['leidos']++;
                        $already = DB::table('dwh_fact_respuestas')->where('respuesta_origen_id',$a->id)->exists();
                        DB::table('dwh_fact_respuestas')->insertOrIgnore([
                            'respuesta_origen_id'=>$a->id,'fecha_id'=>$dateId,'alumno_id'=>$alumnoId,
                            'carrera_id'=>$careerId,'seccion_id'=>$sectionId,
                            'tema_id'=>DB::table('dwh_dim_tema')->where('tema_origen_id',$a->tema_id)->value('id'),
                            'pregunta_id'=>DB::table('dwh_dim_pregunta')->where('pregunta_origen_id',$a->pid)->value('id'),
                            'intento_id'=>$factIntentoId,'resultado'=>$a->estado_respuesta,
                            'puntaje_obtenido'=>$a->puntaje_obtenido,
                            'tiempo_segundos'=>$a->respondida_en ? Carbon::parse($a->respondida_en)->diffInSeconds(Carbon::parse($i->fecha_inicio)) : null,
                            'etl_run_id'=>$runId,'created_at'=>now(),'updated_at'=>now(),
                        ]);
                        $already ? $stats['duplicados']++ : $stats['cargados']++;
                    }
                }
            });
            // Reevalúa el historial completo de forma idempotente. Esto también recupera
            // eventos de intentos que ya estaban cargados antes de habilitar esta detección.
            $eventos = app(DwhStabilityEventDetector::class)->detectar(
                DB::table('intentos as i')
                    ->join('simulacros as s', 's.id', '=', 'i.simulacro_id')
                    ->join('dwh_dim_alumno as a', 'a.usuario_origen_id', '=', 'i.usuario_id')
                    ->where('i.tipo', 'simulacro')
                    ->whereIn('i.estado', ['finalizado', 'enviado_auto'])
                    ->whereNotNull('i.fecha_fin')
                    ->whereNotNull('i.puntaje_total')
                    // La detección de caídas usa la misma regla de validez del CV:
                    // al menos 30 respuestas contestadas; los blancos no cuentan.
                    ->whereExists(function ($query) {
                        $query->selectRaw('1')
                            ->from('respuestas_estudiante as re')
                            ->whereColumn('re.intento_id', 'i.id')
                            ->whereIn('re.estado_respuesta', ['correcta', 'incorrecta', 'doble_marca'])
                            ->groupBy('re.intento_id')
                            ->havingRaw('COUNT(*) >= ?', [AnalyticsService::RESPUESTAS_MINIMAS_ESTABILIDAD]);
                    })
                    ->select(
                        'i.id as intento_origen_id', 'i.usuario_id', 'a.id as alumno_id',
                        'i.tipo', 'i.total_preguntas', 'i.puntaje_total',
                        's.puntaje_correcta', 's.puntaje_incorrecta', 's.puntaje_blanco'
                    )
                    ->orderBy('i.usuario_id')->orderBy('i.fecha_fin')->orderBy('i.id')->cursor(),
                app(DwhConfiguration::class)->get('caida_brusca_pct')
            );
            foreach ($eventos as $evento) {
                DB::table('dwh_eventos_estabilidad')->insertOrIgnore($evento + [
                    'detectado_en' => now(), 'es_simulado' => false,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            // El resumen es una tabla derivada: reconstruirlo evita conservar agregados
            // antiguos en la sección NULL después de reasignar hechos históricos.
            DB::transaction(function () {
                DB::table('dwh_resumen_diario')->delete();

                $summaries = DB::table('dwh_fact_respuestas as r')
                    ->join('dwh_dim_fecha as d', 'd.id', '=', 'r.fecha_id')
                    ->select('d.fecha', 'r.seccion_id', 'r.tema_id')
                    ->selectRaw('COUNT(*) as respuestas, SUM(r.resultado = "incorrecta") as fallas')
                    ->groupBy('d.fecha', 'r.seccion_id', 'r.tema_id')->get();

                foreach ($summaries as $summary) {
                    DB::table('dwh_resumen_diario')->insert([
                        'fecha' => $summary->fecha,
                        'seccion_id' => $summary->seccion_id,
                        'tema_id' => $summary->tema_id,
                        'respuestas' => $summary->respuestas,
                        'fallas' => $summary->fallas,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]);
                }
            });

            $lineage = [
                ['dwh_fact_intentos','intento_origen_id','intentos','id','Identificador natural del intento'],
                ['dwh_fact_intentos','fecha_id','intentos','fecha_inicio','Lookup por fecha calendario'],
                ['dwh_fact_intentos','puntaje','intentos','puntaje_total','Copia de puntaje calculado del intento'],
                ['dwh_fact_intentos','alumno_id','usuarios','id','Lookup de dimensión alumno seudonimizada'],
                ['dwh_fact_respuestas','respuesta_origen_id','respuestas_estudiante','id','Identificador natural de respuesta'],
                ['dwh_fact_respuestas','resultado','respuestas_estudiante','estado_respuesta','Estado de respuesta del simulador'],
                ['dwh_fact_respuestas','tema_id','preguntas','tema_id','Lookup de dimensión tema'],
            ];
            foreach ($lineage as [$destTable, $destColumn, $sourceTable, $sourceColumn, $rule]) {
                DB::table('dwh_linaje')->insert([
                    'tabla_destino' => $destTable, 'columna_destino' => $destColumn,
                    'tabla_origen' => $sourceTable, 'columna_origen' => $sourceColumn,
                    'regla_transformacion' => $rule, 'etl_run_id' => $runId,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('dwh_etl_runs')->where('id',$runId)->update([
                'estado'=>'completado','finalizado_en'=>now(),'registros_leidos'=>$stats['leidos'],
                'registros_cargados'=>$stats['cargados'],'duplicados'=>$stats['duplicados'],
                'rechazados'=>$stats['rechazados'],'updated_at'=>now(),
            ]);
            return ['run_id'=>$runId]+$stats;
        } catch (Throwable $e) {
            DB::table('dwh_etl_runs')->where('id',$runId)->update([
                'estado'=>'fallido','finalizado_en'=>now(),'registros_leidos'=>$stats['leidos'],
                'registros_cargados'=>$stats['cargados'],'duplicados'=>$stats['duplicados'],
                'rechazados'=>$stats['rechazados'],'resumen'=>mb_substr($e->getMessage(),0,60000),'updated_at'=>now(),
            ]);
            DB::table('dwh_etl_errors')->insert([
                'etl_run_id'=>$runId,'tabla_origen'=>'etl','regla'=>'excepcion',
                'detalle'=>mb_substr($e->getMessage(),0,60000),'creado_en'=>now(),
            ]);
            throw $e;
        }
    }

    private function fecha(string $value): int
    {
        $d = Carbon::parse($value);
        return DB::table('dwh_dim_fecha')->where('fecha',$d->toDateString())->value('id')
            ?: DB::table('dwh_dim_fecha')->insertGetId([
                'fecha'=>$d->toDateString(),'dia'=>$d->day,'mes'=>$d->month,'mes_nombre'=>$d->translatedFormat('F'),
                'trimestre'=>$d->quarter,'anio'=>$d->year,'dia_semana'=>$d->dayOfWeekIso,
                'dia_nombre'=>$d->translatedFormat('l'),'fin_semana'=>$d->isWeekend(),
            ]);
    }

    private function carrera(object $i): ?int
    {
        if (!$i->carrera_id || !$i->carrera_nombre) {
            return null;
        }

        $date = Carbon::parse($i->fecha_inicio)->toDateString();
        $attributes = [
            'carrera_nombre' => $i->carrera_nombre,
            'area_postulacion_origen_id' => $i->area_postulacion_id,
            'area_postulacion_nombre' => $i->area_postulacion_nombre,
        ];

        $version = DB::table('dwh_dim_carrera')
            ->where('carrera_origen_id', $i->carrera_id)
            ->where('vigente_desde', '<=', $date)
            ->where(fn ($q) => $q->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>=', $date))
            ->first();

        if ($version && $version->carrera_nombre === $attributes['carrera_nombre']
            && $version->area_postulacion_origen_id == $attributes['area_postulacion_origen_id']
            && $version->area_postulacion_nombre === $attributes['area_postulacion_nombre']) {
            return (int) $version->id;
        }

        // Si el hecho histórico cae dentro de una versión pero trae otros atributos,
        // se divide el intervalo en la fecha efectiva, sin crear periodos superpuestos.
        if ($version) {
            if ($date === $version->vigente_desde) {
                DB::table('dwh_dim_carrera')->where('id', $version->id)
                    ->update($attributes + ['updated_at' => now()]);

                return (int) $version->id;
            }

            $previousDay = Carbon::parse($date)->subDay()->toDateString();
            $wasCurrent = (bool) $version->es_actual && $version->vigente_hasta === null;

            DB::table('dwh_dim_carrera')->where('id', $version->id)->update([
                'vigente_hasta' => $previousDay,
                'es_actual' => false,
                'updated_at' => now(),
            ]);

            return DB::table('dwh_dim_carrera')->insertGetId($attributes + [
                'carrera_origen_id' => $i->carrera_id,
                'vigente_desde' => $date,
                'vigente_hasta' => $version->vigente_hasta,
                'es_actual' => $wasCurrent,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $current = DB::table('dwh_dim_carrera')
            ->where('carrera_origen_id', $i->carrera_id)
            ->where('es_actual', true)
            ->orderByDesc('vigente_desde')
            ->first();

        if ($current && $date > $current->vigente_desde) {
            $previousDay = Carbon::parse($date)->subDay()->toDateString();

            DB::table('dwh_dim_carrera')->where('id', $current->id)->update([
                'vigente_hasta' => $previousDay,
                'es_actual' => false,
                'updated_at' => now(),
            ]);

            return DB::table('dwh_dim_carrera')->insertGetId($attributes + [
                'carrera_origen_id' => $i->carrera_id,
                'vigente_desde' => $date,
                'vigente_hasta' => null,
                'es_actual' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Hecho histórico recibido fuera de orden: ubicar el siguiente periodo
        // y cerrar el nuevo intervalo el día anterior a su inicio.
        $next = DB::table('dwh_dim_carrera')
            ->where('carrera_origen_id', $i->carrera_id)
            ->where('vigente_desde', '>', $date)
            ->orderBy('vigente_desde')
            ->first();

        $endDate = $next
            ? Carbon::parse($next->vigente_desde)->subDay()->toDateString()
            : null;

        return DB::table('dwh_dim_carrera')->insertGetId($attributes + [
            'carrera_origen_id' => $i->carrera_id,
            'vigente_desde' => $date,
            'vigente_hasta' => $endDate,
            'es_actual' => $next === null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function rechazar(int $run, string $table, int $id, string $rule, string $detail): void
    {
        DB::table('dwh_etl_errors')->insert([
            'etl_run_id'=>$run,'tabla_origen'=>$table,'registro_origen_id'=>$id,
            'regla'=>$rule,'detalle'=>$detail,'creado_en'=>now(),
        ]);
    }
}