import unittest

from acciones import MAX_ALUMNOS, TIPO_CREAR_ALUMNOS, extraer_accion, normalizar_alumno, parsear_alumnos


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
        texto = '{"propuesta":{"tipo":"crear_alumnos","datos":[{"dni":"12345678"}]}}'
        esperada = {"tipo": TIPO_CREAR_ALUMNOS, "datos": [{"dni": "12345678"}]}

        self.assertEqual(extraer_accion("proponer_alumnos", texto, "admin"), esperada)
        self.assertIsNone(extraer_accion("proponer_alumnos", texto, "estudiante"))
        self.assertIsNone(extraer_accion("otra_herramienta", texto, "admin"))
        self.assertIsNone(extraer_accion("proponer_alumnos", "no es JSON", "admin"))
        self.assertIsNone(extraer_accion("proponer_alumnos", '{"propuesta":{"tipo":"otro","datos":[]}}', "admin"))
        self.assertIsNone(extraer_accion("proponer_alumnos", '{"propuesta":{"tipo":"crear_alumnos","datos":{}}}', "admin"))

    def test_parsea_tres_lineas_con_punto_y_coma(self):
        alumnos, errores = parsear_alumnos(
            "12345678; Pérez; Juan; 5to; A\n12345679; Ruiz; Ana; 5to; B\n12345680; Soto; Luis; 6to; A"
        )

        self.assertEqual([numero for numero, _ in alumnos], [1, 2, 3])
        self.assertEqual(len(alumnos), 3)
        self.assertEqual(errores, [])

    def test_acepta_tab_y_coma(self):
        alumnos, errores = parsear_alumnos("12345678\tPérez\tJuan\t5to\tA\n12345679,Ruiz,Ana,5to,B")

        self.assertEqual([numero for numero, _ in alumnos], [1, 2])
        self.assertEqual(errores, [])

    def test_limita_siete_alumnos(self):
        linea = "12345678; Pérez; Juan; 5to; A"
        alumnos, errores = parsear_alumnos("\n".join([linea] * (MAX_ALUMNOS + 1)))

        self.assertEqual(alumnos, [])
        self.assertIn("Máximo 7", errores[0])

    def test_rechaza_linea_con_cuatro_campos(self):
        alumnos, errores = parsear_alumnos("12345678; Pérez; Juan; 5to")

        self.assertEqual(alumnos, [])
        self.assertIn("Alumno 1: se esperaban 5 datos", errores[0])

    def test_error_de_dni_conserva_numero_y_otros_validos(self):
        alumnos, errores = parsear_alumnos(
            "12345678; Pérez; Juan; 5to; A\n1234567; Ruiz; Ana; 5to; B\n12345680; Soto; Luis; 6to; A"
        )

        self.assertEqual([numero for numero, _ in alumnos], [1, 3])
        self.assertTrue(errores[0].startswith("Alumno 2: El DNI"))

    def test_detecta_dni_y_persona_repetidos(self):
        _, errores = parsear_alumnos(
            "12345678; Pérez; Juan; 5to; A\n12345678; Ruiz; Ana; 5to; B\n12345680; Pérez; Juan; 5to; A"
        )

        self.assertEqual(len(errores), 2)
        self.assertTrue(all("está repetido en la lista" in error for error in errores))

    def test_rechaza_texto_vacio(self):
        alumnos, errores = parsear_alumnos("  \n")

        self.assertEqual(alumnos, [])
        self.assertIn("Indica al menos un alumno", errores[0])


if __name__ == "__main__":
    unittest.main()
