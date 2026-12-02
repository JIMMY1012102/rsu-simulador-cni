import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import imagenes


class RutaSeguraTest(unittest.TestCase):
    def setUp(self):
        self.temporal = tempfile.TemporaryDirectory()
        self.raiz = Path(self.temporal.name)
        self.banco = self.raiz / "storage" / "app" / "public" / "banco"
        self.banco.mkdir(parents=True)
        self.patch_raiz = patch.object(imagenes, "RAIZ_LARAVEL", self.raiz)
        self.patch_carpeta = patch.object(imagenes, "CARPETA_BANCO", self.banco)
        self.patch_raiz.start()
        self.patch_carpeta.start()

    def tearDown(self):
        self.patch_carpeta.stop()
        self.patch_raiz.stop()
        self.temporal.cleanup()

    def test_ruta_png_valida(self):
        archivo = self.banco / "AM_1.png"
        archivo.write_bytes(b"png")
        self.assertEqual(imagenes.ruta_segura("storage/banco/AM_1.png"), archivo.resolve())
        self.assertEqual(imagenes.mime_de(archivo), "image/png")

    def test_extension_no_permitida(self):
        archivo = self.banco / "AM_1.gif"
        archivo.write_bytes(b"gif")
        self.assertIsNone(imagenes.ruta_segura("storage/banco/AM_1.gif"))

    def test_rechaza_intento_de_subir_directorios(self):
        fuera = self.raiz / "secreto.png"
        fuera.write_bytes(b"png")
        self.assertIsNone(imagenes.ruta_segura("storage/banco/../secreto.png"))

    def test_archivo_inexistente(self):
        self.assertIsNone(imagenes.ruta_segura("storage/banco/no-existe.png"))

    def test_ruta_nula(self):
        self.assertIsNone(imagenes.ruta_segura(None))


if __name__ == "__main__":
    unittest.main()
