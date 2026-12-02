"""Plan de estudio semanal calculado por código: duraciones redondas y suma exacta."""

DIAS = ["Lunes", "Martes", "Miércoles", "Jueves", "Viernes", "Sábado"]
ACTIVIDADES_REFUERZO = [
    "repasar la teoría",
    "resolver 10 preguntas del banco",
    "revisar tus errores del último examen",
]
ACTIVIDAD_MANTENER = "resolver 10 preguntas del banco para mantener tu nivel"
PESOS = (5, 3, 2)          # 50 %, 30 % y 20 % del tiempo
DIAS_POR_PUESTO = (3, 2, 1)  # días para la más débil, la segunda y la mejor


def formato_duracion(minutos: int) -> str:
    """Convierte minutos a texto: 90 -> "1 h 30 min", 60 -> "1 h", 45 -> "45 min"."""
    horas, resto = divmod(int(minutos), 60)
    if horas and resto:
        return f"{horas} h {resto} min"
    if horas:
        return f"{horas} h"
    return f"{resto} min"


def repartir(total: int, pesos) -> list[int]:
    """Reparte unidades enteras según pesos (método del mayor resto); la suma es exacta."""
    suma = sum(pesos)
    exactos = [total * p / suma for p in pesos]
    base = [int(x) for x in exactos]
    orden = sorted(range(len(pesos)), key=lambda i: exactos[i] - base[i], reverse=True)
    for i in orden[: total - sum(base)]:
        base[i] += 1
    return base


def armar_plan(rendimiento: list[dict], horas_semanales: float = 6) -> dict:
    """Elige 2 asignaturas débiles y la mejor, y reparte las horas en bloques redondos."""
    horas = min(max(float(horas_semanales or 6), 1), 40)
    filas = [f for f in rendimiento if f.get("asignatura") and f.get("promedio_porcentaje") is not None]
    if not filas:
        return {"sin_historial": True}

    def pct(f):
        return float(f["promedio_porcentaje"])

    def evaluadas(f):
        return int(f.get("preguntas_evaluadas") or 0)

    # Empates: primero la asignatura con más preguntas evaluadas (más evidencia).
    debiles = sorted(filas, key=lambda f: (pct(f), -evaluadas(f), f["asignatura"]))
    elegidas = debiles[:2]
    mejor = max(filas, key=lambda f: (pct(f), evaluadas(f), f["asignatura"]))
    if mejor not in elegidas:
        elegidas.append(mejor)

    unidad = 30 if horas * 60 >= 180 else 15
    total_unidades = max(1, round(horas * 60 / unidad))
    pesos = PESOS[: len(elegidas)]
    dias_por = list(DIAS_POR_PUESTO) if len(elegidas) == 3 else repartir(6, pesos)
    unidades = repartir(total_unidades, pesos)

    dias, indice_dia = [], 0
    for puesto, (fila, u, nd) in enumerate(zip(elegidas, unidades, dias_por)):
        es_mejor = len(elegidas) == 3 and puesto == 2
        for k, ud in enumerate(repartir(u, [1] * nd)):
            if ud:
                dias.append({
                    "dia": DIAS[indice_dia],
                    "asignatura": fila["asignatura"],
                    "duracion": formato_duracion(ud * unidad),
                    "minutos": ud * unidad,
                    "actividad": ACTIVIDAD_MANTENER if es_mejor else ACTIVIDADES_REFUERZO[k % 3],
                })
            indice_dia += 1

    return {
        "total_semanal": formato_duracion(total_unidades * unidad),
        "asignaturas_debiles": [
            {"asignatura": f["asignatura"], "promedio_porcentaje": f["promedio_porcentaje"]} for f in debiles[:2]
        ],
        "dias": dias,
        "cierre": "Rinde un nuevo examen al final de la semana para medir tu avance.",
    }
