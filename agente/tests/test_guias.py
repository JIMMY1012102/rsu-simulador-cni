"""Comprueba que las guías del panel sean completas y localizables."""

import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from guias import buscar_guia, cargar_guias


class GuiasAdminTest(unittest.TestCase):
    """Verifica los datos y las consultas esperadas del Super_Admin."""

    def test_procesos_tienen_estructura_y_ids_unicos(self):
        procesos = cargar_guias()
        claves = {
            "id", "titulo", "alias", "disponible", "ruta", "menu", "requisitos",
            "pasos", "resultado", "advertencias", "errores",
        }
        ids = [proceso["id"] for proceso in procesos]
        self.assertEqual(len(ids), len(set(ids)))
        for proceso in procesos:
            self.assertTrue(claves.issubset(proceso))

    def test_rutas_y_pasos_segun_disponibilidad(self):
        for proceso in cargar_guias():
            if proceso["disponible"]:
                self.assertTrue(proceso["ruta"].startswith("/administracion"))
                self.assertTrue(proceso["pasos"])
            else:
                self.assertIsNone(proceso["ruta"])
                self.assertTrue(proceso["advertencias"])

    def test_busca_id_de_proceso(self):
        self.assertEqual(buscar_guia("importar_alumnos")["guia"]["id"], "importar_alumnos")

    def test_busca_agregar_alumnos(self):
        self.assertEqual(buscar_guia("¿Cómo agrego alumnos?")["guia"]["id"], "importar_alumnos")

    def test_busca_cargar_preguntas(self):
        self.assertEqual(buscar_guia("como cargo preguntas")["guia"]["id"], "importar_preguntas")

    def test_detecta_error_de_codigo_de_curso(self):
        resultado = buscar_guia("Código de curso no reconocido: ZZ_1")
        self.assertEqual(resultado["guia"]["id"], "importar_preguntas")
        self.assertIn("error_detectado", resultado)

    def test_busca_vaciar_banco(self):
        self.assertEqual(buscar_guia("quiero borrar todo el banco")["guia"]["id"], "vaciar_banco")

    def test_busca_desactivar_al_eliminar_pregunta(self):
        self.assertEqual(buscar_guia("¿cómo elimino una pregunta?")["guia"]["id"], "desactivar_pregunta")

    def test_indica_seccion_no_disponible(self):
        guia = buscar_guia("crear una nueva sección")["guia"]
        self.assertEqual(guia["id"], "catalogo_y_secciones")
        self.assertFalse(guia["disponible"])

    def test_consultas_vacias_y_sin_coincidencia_listan_procesos(self):
        self.assertIn("procesos_disponibles", buscar_guia(""))
        resultado = buscar_guia("xyz123")
        self.assertTrue(resultado["sin_coincidencia"])
        self.assertIn("procesos_disponibles", resultado)


if __name__ == "__main__":
    unittest.main()
