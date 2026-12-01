"""Validación de límites del endpoint FastAPI por rol."""

import unittest

from pydantic import ValidationError

from agente.agente import Solicitud, consulta_docente_admitida


class LimiteMensajePorRolTest(unittest.TestCase):
    def solicitud(self, rol, mensaje):
        return Solicitud(sesion="sesion-test", mensaje=mensaje, rol=rol, usuario_id=1)

    def test_docente_admite_hasta_2000_caracteres(self):
        self.assertEqual(len(self.solicitud("docente", "x" * 2000).mensaje), 2000)

    def test_docente_rechaza_mas_de_2000_caracteres(self):
        with self.assertRaises(ValidationError):
            self.solicitud("docente", "x" * 2001)

    def test_estudiante_y_admin_conservan_limite_de_500(self):
        for rol in ("estudiante", "admin"):
            with self.subTest(rol=rol):
                self.assertEqual(len(self.solicitud(rol, "x" * 500).mensaje), 500)
                with self.assertRaises(ValidationError):
                    self.solicitud(rol, "x" * 501)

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


if __name__ == "__main__":
    unittest.main()
