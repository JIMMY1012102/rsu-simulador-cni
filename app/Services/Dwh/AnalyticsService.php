<?php

namespace App\Services\Dwh;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AnalyticsService
{
    public const RESPUESTAS_MINIMAS_ESTABILIDAD = 30;

    public function estabilidad(int $usuarioId, ?int $seccionId = null): array
    {
        $alumno = DB::table('dwh_dim_alumno')->where('usuario_origen_id', $usuarioId)->first();
        $base = [
            'semaforo' => 'gris',
            'variacion' => null,
            'promedio' => null,
            'simulacros' => 0,
            'respuestas_minimas' => self::RESPUESTAS_MINIMAS_ESTABILIDAD,
            'eventos' => collect(),
        ];

        if (!$alumno) {
            return $base;
        }

        $events = DB::table('dwh_eventos_estabilidad')
            ->where('alumno_id', $alumno->id)
            ->orderByDesc('detectado_en')
            ->limit(10)
            ->get();
        $base['eventos'] = $events;

        // Solo cuentan respuestas contestadas: correctas, incorrectas o doble marca; los blancos se excluyen.
        // Cada simulacro debe alcanzar el mínimo antes de entrar al cálculo de estabilidad.
        $participacion = DB::table('dwh_fact_respuestas')
            ->select('intento_id')
            ->whereIn('resultado', ['correcta', 'incorrecta', 'doble_marca'])
            ->groupBy('intento_id')
            ->havingRaw('COUNT(*) >= ?', [self::RESPUESTAS_MINIMAS_ESTABILIDAD]);

        // El CV solo compara simulacros válidos y con exactamente la misma escala.
        $escala = DB::table('dwh_fact_intentos as f')
            ->joinSub($participacion, 'p', fn ($join) => $join->on('p.intento_id', '=', 'f.id'))
            ->join('dwh_dim_simulacro as s', 's.id', '=', 'f.simulacro_id')
            ->where('f.alumno_id', $alumno->id)
            ->where('f.tipo', 'simulacro')
            ->when($seccionId !== null, fn ($q) => $q->where('f.seccion_id', $seccionId))
            ->whereNotNull('f.puntaje')
            ->orderByDesc('f.fecha_fin')
            ->orderByDesc('f.id')
            ->first([
                's.total_preguntas',
                's.puntaje_correcta',
                's.puntaje_incorrecta',
                's.puntaje_blanco',
            ]);

        if (
            !$escala
            || $escala->total_preguntas === null
            || $escala->puntaje_correcta === null
            || $escala->puntaje_incorrecta === null
            || $escala->puntaje_blanco === null
        ) {
            return $base;
        }

        $scores = DB::table('dwh_fact_intentos as f')
            ->joinSub($participacion, 'p', fn ($join) => $join->on('p.intento_id', '=', 'f.id'))
            ->join('dwh_dim_simulacro as s', 's.id', '=', 'f.simulacro_id')
            ->where('f.alumno_id', $alumno->id)
            ->where('f.tipo', 'simulacro')
            ->when($seccionId !== null, fn ($q) => $q->where('f.seccion_id', $seccionId))
            ->whereNotNull('f.puntaje')
            ->where('s.total_preguntas', $escala->total_preguntas)
            ->where('s.puntaje_correcta', $escala->puntaje_correcta)
            ->where('s.puntaje_incorrecta', $escala->puntaje_incorrecta)
            ->where('s.puntaje_blanco', $escala->puntaje_blanco)
            ->orderByDesc('f.fecha_fin')
            ->orderByDesc('f.id')
            ->limit(10)
            ->pluck('f.puntaje')
            ->reverse()
            ->values();

        $base['simulacros'] = $scores->count();
        $base['promedio'] = $scores->isNotEmpty() ? round((float) $scores->avg(), 3) : null;

        if ($scores->count() < 3) {
            return $base;
        }

        $avg = (float) $scores->avg();
        // El coeficiente de variación no es interpretable con media cero o negativa.
        if ($avg <= 0) {
            return $base;
        }

        $std = sqrt($scores->reduce(fn ($carry, $v) => $carry + (((float) $v - $avg) ** 2), 0) / $scores->count());
        $cv = ($std / abs($avg)) * 100;
        $config = app(DwhConfiguration::class);
        $verde = $config->get('estabilidad_cv_verde');
        $amarillo = max($verde, $config->get('estabilidad_cv_amarillo'));

        $base['semaforo'] = $this->clasificarSemaforo($cv, $verde, $amarillo);
        $base['variacion'] = round($cv, 2);

        return $base;
    }

    /**
     * Clasifica el coeficiente de variación con los mismos límites usados
     * por los dashboards de alumno y docente.
     */
    public function clasificarSemaforo(float $variacion, int $umbralVerde, int $umbralAmarillo): string
    {
        $umbralVerde = max(0, $umbralVerde);
        $umbralAmarillo = max($umbralVerde, $umbralAmarillo);

        return $variacion < $umbralVerde
            ? 'verde'
            : ($variacion <= $umbralAmarillo ? 'amarillo' : 'rojo');
    }

    public function temasDebiles(int $alumnoId, ?int $seccionId = null)
    {
        return DB::table('dwh_fact_respuestas as r')
            ->join('dwh_dim_tema as t', 't.id', '=', 'r.tema_id')
            ->where('r.alumno_id', $alumnoId)
            ->whereIn('r.resultado', ['correcta', 'incorrecta'])
            ->when($seccionId !== null, fn ($q) => $q->where('r.seccion_id', $seccionId))
            ->select('t.id', 't.tema_nombre')
            ->selectRaw('COUNT(*) as respuestas')
            ->selectRaw("SUM(CASE WHEN r.resultado = 'incorrecta' THEN 1 ELSE 0 END) as fallas")
            ->selectRaw("SUM(CASE WHEN r.resultado = 'incorrecta' THEN ABS(COALESCE(r.puntaje_obtenido, 0)) ELSE 0 END) as puntos_perdidos")
            ->selectRaw("SUM(CASE WHEN r.resultado = 'incorrecta' THEN 1 ELSE 0 END) / NULLIF(COUNT(*),0) as tasa_falla")
            ->groupBy('t.id', 't.tema_nombre')
            ->havingRaw('COUNT(*) >= 3')
            ->orderByDesc('puntos_perdidos')
            ->orderByDesc('tasa_falla')
            ->limit(20)
            ->get();
    }

    /**
     * Optimización PSO ligera: partículas compiten por asignar horas a temas
     * priorizados por tasa de falla y volumen. Nunca genera puntajes de admisión.
     */
    public function generarPlan(int $usuarioId, int $horas): int
    {
        if ($horas < 1 || $horas > 60) throw new InvalidArgumentException('Las horas deben estar entre 1 y 60.');
        $alumno = DB::table('dwh_dim_alumno')->where('usuario_origen_id', $usuarioId)->first();
        if (!$alumno) throw new InvalidArgumentException('No existe la dimensión del alumno.');
        $topics = $this->temasDebiles((int) $alumno->id);
        if ($topics->isEmpty()) throw new InvalidArgumentException('Se necesitan al menos tres respuestas por tema para optimizar un plan.');
        $weights = $topics->map(fn ($t) => max(0.01, (float) $t->tasa_falla * log(1 + (int) $t->respuestas) * (1 + log(1 + (float) $t->puntos_perdidos))))->all();
        $n = count($weights);
        $seed = crc32($usuarioId.':'.$horas.':'.now()->toDateString());
        $fitness = function (array $position) use ($weights): float {
            $score = 0.0;
            foreach ($position as $i => $h) $score += $weights[$i] * log(1 + max(0, $h));
            return $score;
        };
        $normalize = function (array $position) use ($horas): array {
            $position = array_map(fn ($v) => max(0.0, (float) $v), $position);
            $sum = array_sum($position);
            if ($sum <= 0) return array_fill(0, count($position), $horas / count($position));
            return array_map(fn ($v) => $v * $horas / $sum, $position);
        };

        // Particle Swarm Optimization: positions, velocities, personal best and global best.
        $particles = [];
        $globalBest = array_fill(0, $n, $horas / $n);
        $globalScore = $fitness($globalBest);
        for ($p = 0; $p < 40; $p++) {
            $raw = [];
            for ($i = 0; $i < $n; $i++) {
                $raw[] = abs(sin($seed + ($p + 1) * 127 + ($i + 1) * 7919)) + 0.01;
            }
            $position = $normalize($raw);
            $score = $fitness($position);
            $particles[$p] = ['x' => $position, 'v' => array_fill(0, $n, 0.0), 'best' => $position, 'score' => $score];
            if ($score > $globalScore) { $globalScore = $score; $globalBest = $position; }
        }
        $convergencia = [$globalScore];
        for ($iteration = 0; $iteration < 60; $iteration++) {
            foreach ($particles as $p => &$particle) {
                $next = [];
                for ($i = 0; $i < $n; $i++) {
                    $r1 = abs(sin($seed + ($iteration + 1) * 31 + ($p + 1) * 17 + $i));
                    $r2 = abs(sin($seed + ($iteration + 1) * 47 + ($p + 1) * 29 + $i));
                    $velocity = 0.55 * $particle['v'][$i]
                        + 1.4 * $r1 * ($particle['best'][$i] - $particle['x'][$i])
                        + 1.4 * $r2 * ($globalBest[$i] - $particle['x'][$i]);
                    $particle['v'][$i] = $velocity;
                    $next[$i] = max(0.0, $particle['x'][$i] + $velocity);
                }
                $particle['x'] = $normalize($next);
                $score = $fitness($particle['x']);
                if ($score > $particle['score']) {
                    $particle['score'] = $score;
                    $particle['best'] = $particle['x'];
                }
                if ($score > $globalScore) { $globalScore = $score; $globalBest = $particle['x']; }
            }
            unset($particle);
            $convergencia[] = $globalScore;
        }
        $best = $globalBest;
        // Línea base voraz: asigna una hora por paso al tema con mayor ganancia marginal.
        $greedy = array_fill(0, $n, 0.0);
        for ($hour = 0; $hour < $horas; $hour++) {
            $bestIndex = 0;
            $bestMarginal = -INF;
            foreach ($weights as $index => $weight) {
                $marginal = $weight / (1 + $greedy[$index]);
                if ($marginal > $bestMarginal) {
                    $bestMarginal = $marginal;
                    $bestIndex = $index;
                }
            }
            $greedy[$bestIndex] += 1;
        }
        $greedyScore = $fitness($greedy);
        $psoScore = $fitness($best);
        $planId = DB::table('dwh_planes_estudio')->insertGetId([
            'alumno_id' => $alumno->id, 'usuario_origen_id' => $usuarioId, 'horas_disponibles' => $horas,
            'algoritmo' => 'PSO', 'es_simulado' => false, 'estado' => 'generado',
            'parametros' => json_encode([
                'particulas' => 40, 'iteraciones' => 60,
                'objetivo' => 'priorizar tasa de fallas, volumen y puntos perdidos',
                'mejora_proyectada' => null,
                'comparacion' => [
                    'linea_base_voraz_score' => round($greedyScore, 6),
                    'pso_score' => round($psoScore, 6),
                    'diferencia_porcentual' => $greedyScore > 0 ? round((($psoScore - $greedyScore) / $greedyScore) * 100, 2) : null,
                    'linea_base_horas' => $greedy,
                ],
                'convergencia' => array_map(fn ($score) => round($score, 6), $convergencia),
            ]),
            'generado_en' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($topics as $i => $topic) {
            DB::table('dwh_plan_detalles')->insert([
                'plan_id' => $planId, 'tema_id' => $topic->id, 'horas_asignadas' => round($best[$i], 2),
                'prioridad' => round($weights[$i], 4), 'tasa_falla_base' => $topic->tasa_falla,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        return $planId;
    }

    public function calidadPreguntas(?int $minimo = null): int
    {
        $minimo = max(1, $minimo ?? app(DwhConfiguration::class)->get('calidad_min_respuestas'));

        // La discriminación se calcula dentro de una misma escala de simulacro;
        // no se mezclan puntajes brutos de pruebas con reglas distintas.
        $answers = DB::table('dwh_fact_respuestas as r')
            ->join('dwh_fact_intentos as f', 'f.id', '=', 'r.intento_id')
            ->join('dwh_dim_simulacro as s', 's.id', '=', 'f.simulacro_id')
            ->whereIn('r.resultado', ['correcta', 'incorrecta'])
            ->whereNotNull('r.puntaje_obtenido')
            ->whereNotNull('f.puntaje')
            ->whereNotNull('s.total_preguntas')
            ->whereNotNull('s.puntaje_correcta')
            ->whereNotNull('s.puntaje_incorrecta')
            ->whereNotNull('s.puntaje_blanco')
            ->get([
                'r.pregunta_id',
                'r.resultado',
                'r.puntaje_obtenido',
                'f.puntaje as puntaje_total',
                's.total_preguntas',
                's.puntaje_correcta',
                's.puntaje_incorrecta',
                's.puntaje_blanco',
            ]);

        $porPregunta = $answers->groupBy('pregunta_id');
        $preguntasActualizadas = [];

        foreach ($porPregunta as $preguntaId => $respuestasPregunta) {
            $porEscala = $respuestasPregunta->groupBy(fn ($item) => implode('|', [
                (int) $item->total_preguntas,
                number_format((float) $item->puntaje_correcta, 3, '.', ''),
                number_format((float) $item->puntaje_incorrecta, 3, '.', ''),
                number_format((float) $item->puntaje_blanco, 3, '.', ''),
            ]));

            // Si una pregunta aparece en varias escalas, se usa la muestra más grande.
            $items = $porEscala->sortByDesc(fn ($grupo) => $grupo->count())->first();
            $n = $items->count();

            if ($n < $minimo) {
                continue;
            }

            $correctas = $items->where('resultado', 'correcta');
            $incorrectas = $items->where('resultado', 'incorrecta');
            $p = $correctas->count() / $n;
            $q = $incorrectas->count() / $n;
            $dificultad = $q;

            // Puntaje corregido: total del intento menos el aporte de esta pregunta.
            $puntajesCorregidos = $items->map(fn ($item) =>
                (float) $item->puntaje_total - (float) $item->puntaje_obtenido
            );
            $media = (float) $puntajesCorregidos->avg();
            $varianza = $puntajesCorregidos->reduce(
                fn ($suma, $valor) => $suma + (((float) $valor - $media) ** 2),
                0
            ) / $n;
            $desviacion = sqrt($varianza);

            $discriminacion = null;
            if ($correctas->isNotEmpty() && $incorrectas->isNotEmpty() && $desviacion > 0) {
                $mediaCorrectas = $correctas->avg(fn ($item) =>
                    (float) $item->puntaje_total - (float) $item->puntaje_obtenido
                );
                $mediaIncorrectas = $incorrectas->avg(fn ($item) =>
                    (float) $item->puntaje_total - (float) $item->puntaje_obtenido
                );

                $discriminacion = max(-1, min(1,
                    (($mediaCorrectas - $mediaIncorrectas) / $desviacion) * sqrt($p * $q)
                ));
            }

            DB::table('dwh_calidad_preguntas')->updateOrInsert(
                ['pregunta_id' => $preguntaId],
                [
                    'respuestas_validas' => $n,
                    'indice_dificultad' => round($dificultad, 4),
                    'indice_discriminacion' => $discriminacion !== null ? round($discriminacion, 4) : null,
                    'interpretacion' => $dificultad >= .7 ? 'dificil' : ($dificultad <= .3 ? 'facil' : 'media'),
                    'calculado_en' => now(),
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );

            $preguntasActualizadas[] = $preguntaId;
        }

        // No se conservan indicadores antiguos cuando una pregunta ya no cumple la muestra.
        DB::table('dwh_calidad_preguntas')
            ->whereNotIn('pregunta_id', $preguntasActualizadas)
            ->update([
                'respuestas_validas' => 0,
                'indice_dificultad' => null,
                'indice_discriminacion' => null,
                'interpretacion' => 'insuficiente',
                'calculado_en' => now(),
                'updated_at' => now(),
            ]);

        return count($preguntasActualizadas);
    }

    /**
     * Cuenta alumnos cuyo primer simulacro posterior a su último plan
     * supera el último simulacro previo, comparando exactamente la misma escala.
     *
     * Solo se considera el plan más reciente de cada alumno para evitar
     * contabilizar varias veces a una misma persona.
     */
    public function alumnosConMejoraObservada(): int
    {
        $planes = DB::table('dwh_planes_estudio')
            ->orderByDesc('generado_en')
            ->orderByDesc('id')
            ->get(['alumno_id', 'generado_en'])
            ->unique('alumno_id');

        $mejoras = 0;

        foreach ($planes as $plan) {
            $anterior = DB::table('dwh_fact_intentos as f')
                ->join('dwh_dim_simulacro as s', 's.id', '=', 'f.simulacro_id')
                ->where('f.alumno_id', $plan->alumno_id)
                ->where('f.tipo', 'simulacro')
                ->whereNotNull('f.fecha_fin')
                ->whereNotNull('f.puntaje')
                ->where('f.fecha_fin', '<=', $plan->generado_en)
                ->orderByDesc('f.fecha_fin')
                ->orderByDesc('f.id')
                ->first([
                    'f.puntaje',
                    's.total_preguntas',
                    's.puntaje_correcta',
                    's.puntaje_incorrecta',
                    's.puntaje_blanco',
                ]);

            if (
                !$anterior
                || $anterior->total_preguntas === null
                || $anterior->puntaje_correcta === null
                || $anterior->puntaje_incorrecta === null
                || $anterior->puntaje_blanco === null
            ) {
                // Una escala incompleta no permite afirmar que dos puntajes sean comparables.
                continue;
            }

            $posteriorQuery = DB::table('dwh_fact_intentos as f')
                ->join('dwh_dim_simulacro as s', 's.id', '=', 'f.simulacro_id')
                ->where('f.alumno_id', $plan->alumno_id)
                ->where('f.tipo', 'simulacro')
                ->whereNotNull('f.fecha_fin')
                ->whereNotNull('f.puntaje')
                ->where('f.fecha_fin', '>', $plan->generado_en);

            foreach ([
                'total_preguntas' => $anterior->total_preguntas,
                'puntaje_correcta' => $anterior->puntaje_correcta,
                'puntaje_incorrecta' => $anterior->puntaje_incorrecta,
                'puntaje_blanco' => $anterior->puntaje_blanco,
            ] as $columna => $valor) {
                $valor === null
                    ? $posteriorQuery->whereNull('s.'.$columna)
                    : $posteriorQuery->where('s.'.$columna, $valor);
            }

            $posterior = $posteriorQuery
                ->orderBy('f.fecha_fin')
                ->orderBy('f.id')
                ->value('f.puntaje');

            if ($posterior !== null && (float) $posterior > (float) $anterior->puntaje) {
                $mejoras++;
            }
        }

        return $mejoras;
    }

    public function reporteCalidad(bool $persistir = true): array
    {
        $checks = [
            ['dwh_fact_intentos', 'alumno_nulo', DB::table('dwh_fact_intentos')->whereNull('alumno_id')->count()],
            ['dwh_fact_intentos', 'fecha_nula', DB::table('dwh_fact_intentos')->whereNull('fecha_id')->count()],
            ['dwh_fact_intentos', 'alumno_sin_dimension', DB::table('dwh_fact_intentos as f')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('dwh_dim_alumno as a')->whereColumn('a.id', 'f.alumno_id'))->count()],
            ['dwh_fact_intentos', 'fecha_sin_dimension', DB::table('dwh_fact_intentos as f')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('dwh_dim_fecha as d')->whereColumn('d.id', 'f.fecha_id'))->count()],
            ['dwh_fact_respuestas', 'alumno_nulo', DB::table('dwh_fact_respuestas')->whereNull('alumno_id')->count()],
            ['dwh_fact_respuestas', 'fecha_nula', DB::table('dwh_fact_respuestas')->whereNull('fecha_id')->count()],
            ['dwh_fact_respuestas', 'alumno_sin_dimension', DB::table('dwh_fact_respuestas as f')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('dwh_dim_alumno as a')->whereColumn('a.id', 'f.alumno_id'))->count()],
            ['dwh_fact_respuestas', 'fecha_sin_dimension', DB::table('dwh_fact_respuestas as f')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('dwh_dim_fecha as d')->whereColumn('d.id', 'f.fecha_id'))->count()],
            ['dwh_fact_respuestas', 'tema_sin_dimension', DB::table('dwh_fact_respuestas as f')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('dwh_dim_tema as t')->whereColumn('t.id', 'f.tema_id'))->count()],
            ['dwh_fact_respuestas', 'pregunta_sin_dimension', DB::table('dwh_fact_respuestas as f')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('dwh_dim_pregunta as p')->whereColumn('p.id', 'f.pregunta_id'))->count()],
            ['dwh_fact_respuestas', 'intento_sin_hecho', DB::table('dwh_fact_respuestas as f')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('dwh_fact_intentos as i')->whereColumn('i.id', 'f.intento_id'))->count()],
            ['dwh_fact_respuestas', 'resultado_no_reconocido', DB::table('dwh_fact_respuestas')->whereNotNull('resultado')->whereNotIn('resultado', ['correcta', 'incorrecta', 'en_blanco', 'doble_marca'])->count()],
            ['dwh_fact_respuestas', 'puntaje_estado_incompatible', DB::table('dwh_fact_respuestas')->where(function ($q) {
                $q->whereNull('resultado')
                    ->orWhereNull('puntaje_obtenido')
                    ->orWhere(fn ($q) => $q->where('resultado', 'correcta')->where('puntaje_obtenido', '<=', 0))
                    ->orWhere(fn ($q) => $q->where('resultado', 'incorrecta')->where('puntaje_obtenido', '>', 0))
                    ->orWhere(fn ($q) => $q->where('resultado', 'en_blanco')->where('puntaje_obtenido', '<', 0))
                    ->orWhere(fn ($q) => $q->where('resultado', 'doble_marca')->where('puntaje_obtenido', '<', 0));
            })->count()],
        ];
        foreach ($checks as [$table, $rule, $count]) {
            if ($persistir) DB::table('dwh_reportes_calidad')->insert([
                'regla' => $rule, 'tabla_dwh' => $table, 'registros_afectados' => $count,
                'detalle' => 'Validación automática de calidad DWH.', 'generado_en' => now(),
            ]);
        }
        return array_map(fn ($c) => ['tabla' => $c[0], 'regla' => $c[1], 'afectados' => $c[2]], $checks);
    }

    public function reconstruirResumenes(): int
    {
        $rows = DB::table('dwh_fact_respuestas as r')
            ->join('dwh_dim_fecha as d', 'd.id', '=', 'r.fecha_id')
            ->select('d.fecha', 'r.seccion_id', 'r.tema_id')
            ->selectRaw('COUNT(*) as respuestas, SUM(r.resultado = "incorrecta") as fallas')
            ->groupBy('d.fecha', 'r.seccion_id', 'r.tema_id')->get();
        foreach ($rows as $row) {
            DB::table('dwh_resumen_diario')->updateOrInsert(
                ['fecha' => $row->fecha, 'seccion_id' => $row->seccion_id, 'tema_id' => $row->tema_id],
                ['respuestas' => $row->respuestas, 'fallas' => $row->fallas, 'updated_at' => now(), 'created_at' => now()]
            );
        }
        return $rows->count();
    }

    public function detectarSimilitudes(): int
    {
        $pairs = DB::table('dwh_fact_respuestas as a')
            ->join('dwh_fact_respuestas as b', function ($join) {
                $join->on('a.pregunta_id', '=', 'b.pregunta_id')
                    ->whereColumn('a.intento_id', '<', 'b.intento_id');
            })
            ->join('dwh_fact_intentos as ia', 'ia.id', '=', 'a.intento_id')
            ->join('dwh_fact_intentos as ib', 'ib.id', '=', 'b.intento_id')
            ->whereRaw('ABS(TIMESTAMPDIFF(MINUTE, ia.fecha_inicio, ib.fecha_inicio)) <= 30')
            ->select('ia.intento_origen_id as intento_a', 'ib.intento_origen_id as intento_b')
            ->selectRaw('COUNT(*) as compartidas')
            ->selectRaw('SUM(a.resultado = b.resultado) as iguales')
            ->groupBy('ia.intento_origen_id', 'ib.intento_origen_id')
            ->havingRaw('COUNT(*) >= 5 AND SUM(a.resultado = b.resultado) / COUNT(*) >= 0.90')
            ->get();
        foreach ($pairs as $pair) {
            DB::table('dwh_alertas_similitud')->updateOrInsert(
                ['intento_a' => $pair->intento_a, 'intento_b' => $pair->intento_b],
                ['preguntas_compartidas' => $pair->compartidas,
                    'coincidencia_respuestas' => $pair->iguales / max(1, $pair->compartidas),
                    'estado' => 'para_revision', 'es_simulado' => false, 'detectado_en' => now()]
            );
        }
        return $pairs->count();
    }

    public function benchmark(): array
    {
        $queries = [
            'transaccional' => fn () => DB::table('intentos as i')->join('usuarios as u', 'u.id', '=', 'i.usuario_id')
                ->whereIn('i.estado', ['finalizado', 'enviado_auto'])->whereNotNull('i.fecha_fin')->count(),
            'dwh' => fn () => DB::table('dwh_fact_intentos')->count(),
        ];
        $results = [];
        foreach ($queries as $origin => $query) {
            $start = microtime(true);
            $rows = (int) $query();
            $ms = (microtime(true) - $start) * 1000;
            DB::table('dwh_benchmark_consultas')->insert([
                'consulta' => 'conteo_intentos_finalizados', 'origen' => $origin,
                'duracion_ms' => round($ms, 3), 'filas_resultado' => $rows,
                'version' => 'baseline-v1', 'medido_en' => now(),
            ]);
            $results[] = ['origen' => $origin, 'duracion_ms' => round($ms, 3), 'filas' => $rows];
        }
        return $results;
    }

    public function olap(string $operacion)
    {
        return match ($operacion) {
            'drill-down' => DB::table('dwh_fact_respuestas as r')
                ->leftJoin('dwh_dim_carrera as c', 'c.id', '=', 'r.carrera_id')
                ->leftJoin('dwh_dim_seccion as s', 's.id', '=', 'r.seccion_id')
                ->join('dwh_dim_tema as t', 't.id', '=', 'r.tema_id')
                ->whereIn('r.resultado', ['correcta', 'incorrecta'])
                ->selectRaw("
                    COALESCE(c.carrera_nombre, 'Sin carrera asignada') as carrera,
                    COALESCE(s.seccion_nombre, 'Sin sección asignada') as salon,
                    t.tema_nombre
                ")
                ->selectRaw('
                    COUNT(*) as respuestas,
                    SUM(r.resultado = "incorrecta") as fallas,
                    SUM(
                        CASE
                            WHEN r.resultado = "incorrecta"
                            AND r.puntaje_obtenido < 0
                            THEN ABS(r.puntaje_obtenido)
                            ELSE 0
                        END
                    ) as puntos_perdidos
                ')
                ->groupByRaw("
                    COALESCE(c.carrera_nombre, 'Sin carrera asignada'),
                    COALESCE(s.seccion_nombre, 'Sin sección asignada'),
                    t.tema_nombre
                ")
                ->orderBy('carrera')
                ->orderBy('salon')
                ->orderBy('t.tema_nombre')
                ->limit(500)
                ->get(),

            'roll-up' => DB::table('dwh_fact_intentos as f')
                ->join('dwh_dim_fecha as d', 'd.id', '=', 'f.fecha_id')
                ->select('d.anio', 'd.mes')
                ->selectRaw('COUNT(*) intentos, AVG(f.puntaje) promedio')
                ->groupBy('d.anio', 'd.mes')
                ->orderBy('d.anio')
                ->orderBy('d.mes')
                ->get(),

            'slice' => DB::table('dwh_fact_intentos as f')
                ->join('dwh_dim_fecha as d', 'd.id', '=', 'f.fecha_id')
                ->where('d.anio', now()->year)
                ->select('d.fecha')
                ->selectRaw('COUNT(*) intentos, AVG(f.puntaje) promedio')
                ->groupBy('d.fecha')
                ->get(),

            'dice' => DB::table('dwh_fact_respuestas as r')
                ->leftJoin('dwh_dim_carrera as c', 'c.id', '=', 'r.carrera_id')
                ->leftJoin('dwh_dim_seccion as s', 's.id', '=', 'r.seccion_id')
                ->join('dwh_dim_tema as t', 't.id', '=', 'r.tema_id')
                ->whereIn('r.resultado', ['correcta', 'incorrecta'])
                ->selectRaw("
                    COALESCE(c.carrera_nombre, 'Sin carrera asignada') as carrera,
                    COALESCE(s.seccion_nombre, 'Sin sección asignada') as salon,
                    t.tema_nombre
                ")
                ->selectRaw('
                    COUNT(*) as respuestas,
                    SUM(r.resultado = "incorrecta") as fallas
                ')
                ->groupByRaw("
                    COALESCE(c.carrera_nombre, 'Sin carrera asignada'),
                    COALESCE(s.seccion_nombre, 'Sin sección asignada'),
                    t.tema_nombre
                ")
                ->orderBy('carrera')
                ->orderBy('salon')
                ->limit(100)
                ->get(),

            'pivot' => DB::table('dwh_fact_respuestas as r')
                ->join('dwh_dim_tema as t', 't.id', '=', 'r.tema_id')
                ->select('t.tema_nombre')
                ->selectRaw('
                    SUM(r.resultado = "correcta") correctas,
                    SUM(r.resultado = "incorrecta") incorrectas
                ')
                ->groupBy('t.tema_nombre')
                ->limit(100)
                ->get(),

            default => throw new InvalidArgumentException('Operación OLAP no válida.'),
        };
    }
}
