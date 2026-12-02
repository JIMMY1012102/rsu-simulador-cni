import unittest

from plan_estudio import armar_plan, formato_duracion

FILAS = [
    {"asignatura": "Biología", "promedio_porcentaje": "0.00", "preguntas_evaluadas": 44},
    {"asignatura": "Física", "promedio_porcentaje": "0.00", "preguntas_evaluadas": 154},
    {"asignatura": "Química", "promedio_porcentaje": "0.00", "preguntas_evaluadas": 110},
    {"asignatura": "Aritmética", "promedio_porcentaje": "1.52", "preguntas_evaluadas": 66},
    {"asignatura": "Inglés", "promedio_porcentaje": "9.09", "preguntas_evaluadas": 22},
]


class PlanEstudioTest(unittest.TestCase):
    def test_formato_duracion(self):
        self.assertEqual(formato_duracion(90), "1 h 30 min")
        self.assertEqual(formato_duracion(60), "1 h")
        self.assertEqual(formato_duracion(45), "45 min")

    def test_suma_exacta_y_bloques_de_30_minutos(self):
        for horas in (3, 6, 8, 10):
            plan = armar_plan(FILAS, horas)
            minutos = [d["minutos"] for d in plan["dias"]]
            self.assertEqual(sum(minutos), horas * 60)
            self.assertTrue(all(m % 30 == 0 for m in minutos))

    def test_pocas_horas_usa_bloques_de_15_minutos(self):
        plan = armar_plan(FILAS, 1)
        self.assertEqual(sum(d["minutos"] for d in plan["dias"]), 60)
        self.assertTrue(all(d["minutos"] % 15 == 0 for d in plan["dias"]))

    def test_empate_prioriza_mas_preguntas_evaluadas_y_solo_refuerza_las_debiles(self):
        plan = armar_plan(FILAS, 6)
        self.assertEqual([a["asignatura"] for a in plan["asignaturas_debiles"]], ["Física", "Química"])
        self.assertEqual(plan["dias"][-1]["asignatura"], "Biología")
        self.assertNotIn("Inglés", [d["asignatura"] for d in plan["dias"]])
        self.assertEqual(plan["dias"][0]["dia"], "Lunes")

    def test_ocho_horas_da_duraciones_redondas(self):
        plan = armar_plan(FILAS, 8)
        self.assertEqual([d["duracion"] for d in plan["dias"]],
                         ["1 h 30 min", "1 h 30 min", "1 h", "1 h 30 min", "1 h", "1 h 30 min"])

    def test_una_sola_asignatura_usa_los_seis_dias(self):
        plan = armar_plan(FILAS[:1], 6)
        self.assertEqual(len(plan["dias"]), 6)
        self.assertEqual(sum(d["minutos"] for d in plan["dias"]), 360)

    def test_sin_historial(self):
        self.assertEqual(armar_plan([], 6), {"sin_historial": True})


if __name__ == "__main__":
    unittest.main()
