import unittest

from scripts.ocr_banco import normalizar_espacios, quitar_numero_inicial, requiere_revision


class FuncionesOcrTest(unittest.TestCase):
    def test_quita_numero_y_punto(self):
        self.assertEqual(quitar_numero_inicial(" 89. El gráfico muestra"), "El gráfico muestra")

    def test_quita_numero_y_parentesis(self):
        self.assertEqual(quitar_numero_inicial("12 ) Texto"), "Texto")

    def test_normaliza_espacios(self):
        self.assertEqual(normalizar_espacios("  una\n  pregunta   simple "), "una pregunta simple")

    def test_regla_revisar(self):
        texto = "Este enunciado tiene suficiente longitud"
        self.assertEqual(requiere_revision(75, texto, "no"), "no")
        self.assertEqual(requiere_revision(74, texto, "no"), "si")
        self.assertEqual(requiere_revision(90, "corto", "no"), "si")
        self.assertEqual(requiere_revision(90, texto, "si"), "si")


if __name__ == "__main__":
    unittest.main()
