import unittest

from acciones import TIPO_CREAR_ALUMNO, extraer_accion, normalizar_alumno


class AccionesTest(unittest.TestCase):
    def test_normaliza_alumno_valido_con_espacios_extra(self):
        datos, error = normalizar_alumno(" 12345678 ", "  Pérez   Soto ", " Juan   Carlos ", " 5to ", " A ")

        self.assertIsNone(error)
        self.assertEqual(datos, {
            "dni": "12345678", "apellidos": "Pérez Soto", "nombres": "Juan Carlos",
            "grado": "5to", "seccion": "A",
        })

    def test_rechaza_dni_invalido(self):
        for dni in ("1234567", "1234567a", "1.2e7"):
            with self.subTest(dni=dni):
                datos, error = normalizar_alumno(dni, "Pérez", "Juan", "5to", "A")
                self.assertIsNone(datos)
                self.assertIsNotNone(error)

    def test_rechaza_nombres_vacios_o_sin_letras(self):
        for nombres in ("", "   ", "12345"):
            with self.subTest(nombres=nombres):
                datos, error = normalizar_alumno("12345678", "Pérez", nombres, "5to", "A")
                self.assertIsNone(datos)
                self.assertIsNotNone(error)

    def test_rechaza_longitudes_excesivas(self):
        for grado, seccion in (("G" * 21, "A"), ("5to", "S" * 11)):
            with self.subTest(grado=len(grado), seccion=len(seccion)):
                datos, error = normalizar_alumno("12345678", "Pérez", "Juan", grado, seccion)
                self.assertIsNone(datos)
                self.assertIsNotNone(error)

    def test_extrae_solo_propuesta_de_la_herramienta_admin(self):
        texto = '{"propuesta":{"tipo":"crear_alumno","datos":{"dni":"12345678"}}}'
        esperada = {"tipo": TIPO_CREAR_ALUMNO, "datos": {"dni": "12345678"}}

        self.assertEqual(extraer_accion("proponer_alumno", texto, "admin"), esperada)
        self.assertIsNone(extraer_accion("proponer_alumno", texto, "estudiante"))
        self.assertIsNone(extraer_accion("otra_herramienta", texto, "admin"))
        self.assertIsNone(extraer_accion("proponer_alumno", "no es JSON", "admin"))
        self.assertIsNone(extraer_accion("proponer_alumno", '{"propuesta":{"tipo":"otro"}}', "admin"))


if __name__ == "__main__":
    unittest.main()
