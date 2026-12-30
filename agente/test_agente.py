"""Validación de límites del endpoint FastAPI por rol."""

import unittest
import importlib.util
from pathlib import Path

from pydantic import ValidationError

_spec = importlib.util.spec_from_file_location(
    "agente_fastapi_prueba", Path(__file__).with_name("agente.py")
)
_modulo = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(_modulo)
Solicitud = _modulo.Solicitud
consulta_docente_admitida = _modulo.consulta_docente_admitida
formatear_respuesta_docente = _modulo.formatear_respuesta_docente
clasificar_consulta_docente = _modulo.clasificar_consulta_docente


class LimiteMensajePorRolTest(unittest.TestCase):
    def solicitud(self, rol, mensaje):
        return Solicitud(sesion="sesion-test", mensaje=mensaje, rol=rol, usuario_id=1)

    def test_docente_admite_hasta_500_caracteres(self):
        self.assertEqual(len(self.solicitud("docente", "x" * 500).mensaje), 500)

    def test_docente_rechaza_mas_de_500_caracteres(self):
        with self.assertRaises(ValidationError):
            self.solicitud("docente", "x" * 501)

    def test_estudiante_conserva_500_y_admin_admite_1000(self):
        for rol in ("estudiante",):
            with self.subTest(rol=rol):
                self.assertEqual(len(self.solicitud(rol, "x" * 500).mensaje), 500)
                with self.assertRaises(ValidationError):
                    self.solicitud(rol, "x" * 501)
        self.assertEqual(len(self.solicitud("admin", "x" * 1000).mensaje), 1000)
        with self.assertRaises(ValidationError):
            self.solicitud("admin", "x" * 1001)

    def test_davis_rechaza_consultas_ajenas_a_su_ambito(self):
        self.assertFalse(consulta_docente_admitida("Cómo hacer un huevo frito"))

    def test_davis_acepta_consultas_de_datos_y_pedagogia(self):
        for mensaje in (
            "¿Cuántos simulacros tiene mi sección?",
            "¿Qué actividad uso para reforzar matemática?",
            "¿Cuál es el promedio por área?",
        ):
            with self.subTest(mensaje=mensaje):
                self.assertTrue(consulta_docente_admitida(mensaje))

    def test_davis_acepta_seguimientos_breves_en_historial_academico(self):
        self.assertTrue(consulta_docente_admitida("¿Y cuál es la mejor?", tiene_historial_docente=True))
        self.assertFalse(consulta_docente_admitida("¿Y cuál es la mejor?"))
        self.assertFalse(consulta_docente_admitida("¿Cómo hacer un huevo frito?", tiene_historial_docente=True))

    def test_respuesta_individual_usa_el_resultado_mcp_y_es_breve(self):
        respuesta = formatear_respuesta_docente(
            "consultar_resultado_estudiante_area",
            '{"datos_disponibles":true,"resultados":[{"nombres":"02","apellidos":"Ficticio",'
            '"area":"Habilidad Matemática","simulacro":"Simulacro 2","puntaje":"12.50",'
            '"porcentaje":"75.00"}]}'
        )
        self.assertIn("02 Ficticio", respuesta)
        self.assertIn("12.50 puntos", respuesta)
        self.assertIn("75.00%", respuesta)
        self.assertLessEqual(len(respuesta.split()), 35)

    def test_respuesta_de_roster_menciona_nombres_solo_desde_mcp(self):
        respuesta = formatear_respuesta_docente(
            "consultar_estudiantes_activos_seccion",
            '{"datos_disponibles":true,"total_estudiantes_activos":1,"lista_limitada":false,'
            '"estudiantes":[{"nombres":"Estudiante","apellidos":"Ficticio"}]}'
        )
        self.assertIn("1 estudiante activo", respuesta)
        self.assertIn("Estudiante Ficticio", respuesta)

    def test_sin_datos_mcp_no_inventa_resultado(self):
        respuesta = formatear_respuesta_docente(
            "consultar_resultado_estudiante_area",
            '{"datos_disponibles":false,"motivo":"No encontré resultados"}'
        )
        self.assertIn("No encontré", respuesta)
        self.assertNotIn("puntos", respuesta)

    def test_preguntas_factuales_claras_se_rutean_directo_a_mcp(self):
        self.assertEqual(
            clasificar_consulta_docente(
                "Mi alumno ficticio 02, ¿qué puntaje tiene en Habilidad Matemática?"
            ),
            (
                "consultar_resultado_estudiante_area",
                {"estudiante": "ficticio 02", "area": "Habilidad Matemática"},
            ),
        )
        self.assertEqual(
            clasificar_consulta_docente(
                "¿Cuántos estudiantes activos tengo y cuáles son sus nombres?"
            )[0],
            "consultar_estudiantes_activos_seccion",
        )
        self.assertEqual(
            clasificar_consulta_docente("¿Qué alumnos rindieron el simulador 2?"),
            ("consultar_estudiantes_por_simulacro", {"simulacro": "2"}),
        )
        self.assertEqual(
            clasificar_consulta_docente(
                "¿Quiénes son los estudiantes que rindieron el simulador en simulador 2?"
            ),
            ("consultar_estudiantes_por_simulacro", {"simulacro": "2"}),
        )

    def test_consulta_pedagogica_se_mantiene_en_ruta_gemini(self):
        self.assertIsNone(
            clasificar_consulta_docente("¿Qué actividad puedo usar para reforzar matemática?")
        )


if __name__ == "__main__":
    unittest.main()
