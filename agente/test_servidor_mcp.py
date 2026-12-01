"""Pruebas de aislamiento por rol para el servidor MCP, sin conexión real a MariaDB."""

import importlib.util
import json
import os
from pathlib import Path
import sys
import types
import unittest
import inspect
from unittest.mock import patch


AGENTE_DIR = Path(__file__).resolve().parent


class FakeFastMCP:
    def __init__(self, _nombre):
        self.tools = {}

    def tool(self, description=""):
        def registrar(funcion):
            self.tools[funcion.__name__] = funcion
            return funcion
        return registrar


def dependencias_falsas():
    dotenv = types.ModuleType("dotenv")
    dotenv.load_dotenv = lambda *_args, **_kwargs: None

    mysql = types.ModuleType("mysql")
    connector = types.ModuleType("mysql.connector")
    connector.connect = lambda **_kwargs: None
    mysql.connector = connector

    mcp = types.ModuleType("mcp")
    mcp_server = types.ModuleType("mcp.server")
    fastmcp = types.ModuleType("mcp.server.fastmcp")
    fastmcp.FastMCP = FakeFastMCP

    return {
        "dotenv": dotenv,
        "mysql": mysql,
        "mysql.connector": connector,
        "mcp": mcp,
        "mcp.server": mcp_server,
        "mcp.server.fastmcp": fastmcp,
    }


def cargar_servidor(rol):
    """Carga el servidor como proceso MCP aislado para el rol indicado."""
    nombre = f"servidor_mcp_prueba_{rol}"
    spec = importlib.util.spec_from_file_location(nombre, AGENTE_DIR / "servidor_mcp.py")
    modulo = importlib.util.module_from_spec(spec)
    with patch.dict(os.environ, {"AGENTE_ROL": rol, "AGENTE_USUARIO_ID": "41"}), \
            patch.dict(sys.modules, dependencias_falsas()):
        spec.loader.exec_module(modulo)
    return modulo


class ServidorMcpRolesTest(unittest.TestCase):
    def test_estudiante_conserva_solo_sus_herramientas(self):
        servidor = cargar_servidor("estudiante")
        self.assertIn("consultar_mis_resultados", servidor.mcp.tools)
        self.assertNotIn("consultar_resumen_seccion", servidor.mcp.tools)

    def test_administrador_conserva_sus_herramientas(self):
        servidor = cargar_servidor("admin")
        self.assertIn("resumen_general", servidor.mcp.tools)
        self.assertIn("rendimiento_por_seccion", servidor.mcp.tools)
        self.assertNotIn("consultar_resumen_seccion", servidor.mcp.tools)

    def test_docente_recibe_solo_herramientas_docentes(self):
        servidor = cargar_servidor("docente")
        self.assertEqual(
            set(servidor.mcp.tools),
            {
                "consultar_resumen_seccion",
                "consultar_mejor_estudiante",
                "consultar_rendimiento_por_area",
                "consultar_resultados_simulacro",
                "consultar_evolucion_seccion",
            },
        )

    def test_identidad_y_seccion_no_son_argumentos_de_herramientas(self):
        servidor = cargar_servidor("docente")
        for funcion in servidor.mcp.tools.values():
            parametros = inspect.signature(funcion).parameters
            self.assertNotIn("usuario_id", parametros)
            self.assertNotIn("seccion_id", parametros)

    def test_seccion_se_resuelve_con_id_confiable_y_docente_activo(self):
        servidor = cargar_servidor("docente")
        with patch.object(servidor, "consultar", return_value=json.dumps([
            {"seccion_id": 9, "nombre": "A", "grado": "5to"}
        ])) as consultar:
            self.assertEqual(servidor.seccion_docente()["seccion_id"], 9)

        sql, params = consultar.call_args.args
        self.assertEqual(params, (41,))
        self.assertIn("d.id = %s", sql)
        self.assertIn("d.rol = 'docente'", sql)
        self.assertIn("d.activo = 1", sql)
        self.assertIn("s.activo = 1", sql)

    def test_seccion_sin_asignar_devuelve_mensaje_controlado(self):
        servidor = cargar_servidor("docente")
        with patch.object(servidor, "consultar", return_value="[]") as consultar:
            respuesta = json.loads(servidor.consultar_resumen_seccion())

        self.assertFalse(respuesta["datos_disponibles"])
        self.assertIn("sección activa", respuesta["motivo"])
        consultar.assert_called_once()

    def test_resumen_filtra_seccion_y_estudiantes_activos(self):
        servidor = cargar_servidor("docente")
        resumen = {
            "seccion": "A", "grado": "5to", "estudiantes_activos": 0,
            "evaluaciones_calificadas": 0, "simulacros_con_resultados": 0,
            "promedio_puntaje": None,
        }
        with patch.object(servidor, "consultar", side_effect=[
            json.dumps([{"seccion_id": 9, "nombre": "A", "grado": "5to"}]),
            json.dumps([resumen]),
        ]) as consultar:
            respuesta = json.loads(servidor.consultar_resumen_seccion())

        self.assertTrue(respuesta["datos_disponibles"])
        self.assertEqual(respuesta["estudiantes_activos"], 0)
        sql, params = consultar.call_args.args
        self.assertEqual(params, (9,))
        self.assertIn("estudiantes_con_resultado", sql)
        self.assertIn("u.rol = 'estudiante' AND u.activo = 1", sql)
        self.assertIn("i.puntaje_total IS NOT NULL", sql)

    def test_herramientas_de_resultados_son_select_acotados_y_parametrizados(self):
        servidor = cargar_servidor("docente")
        nombres = (
            "consultar_rendimiento_por_area",
            "consultar_resultados_simulacro",
            "consultar_evolucion_seccion",
        )
        for nombre in nombres:
            with self.subTest(herramienta=nombre):
                with patch.object(servidor, "consultar", side_effect=[
                    json.dumps([{"seccion_id": 9, "nombre": "A", "grado": "5to"}]),
                    "[]",
                ]) as consultar:
                    getattr(servidor, nombre)(limite=500)

                sql, params = consultar.call_args.args
                self.assertTrue(sql.lstrip().upper().startswith("SELECT"))
                self.assertIn("WHERE", sql.upper())
                filtro_seccion = "sec.id = %s" if nombre == "consultar_resultados_simulacro" else "s.id = %s"
                self.assertIn(filtro_seccion, sql)
                self.assertNotIn("JOIN usuarios d", sql)
                self.assertIn("activo = 1", sql)
                self.assertIn("u.rol = 'estudiante' AND u.activo = 1", sql)
                self.assertIn("LIMIT %s", sql)
                self.assertEqual(params[0], 9)
                self.assertEqual(params[-1], 20 if nombre != "consultar_evolucion_seccion" else 30)

                if nombre in ("consultar_resultados_simulacro", "consultar_evolucion_seccion"):
                    self.assertIn("COUNT(DISTINCT i.id)", sql)
                if nombre == "consultar_rendimiento_por_area":
                    self.assertIn("GROUP BY intento_id, area_id", sql)
                    self.assertIn("COUNT(DISTINCT i.id)", sql)

    def test_mejor_estudiante_se_aisla_a_seccion_y_usa_promedio_real(self):
        servidor = cargar_servidor("docente")
        respuesta = {"nombres": "Alumno", "apellidos": "Demo", "promedio_puntaje": "90.00", "intentos_calificados": 2}
        with patch.object(servidor, "consultar", side_effect=[
            json.dumps([{"seccion_id": 9, "nombre": "A", "grado": "5to"}]),
            json.dumps([respuesta]),
        ]) as consultar:
            resultado = json.loads(servidor.consultar_mejor_estudiante())

        self.assertTrue(resultado["datos_disponibles"])
        self.assertEqual(resultado["promedio_puntaje"], "90.00")
        sql, params = consultar.call_args.args
        self.assertEqual(params, (9,))
        self.assertIn("AVG(i.puntaje_total)", sql)
        self.assertIn("u.seccion_id = s.id", sql)
        self.assertIn("u.activo = 1", sql)
        self.assertIn("sm.activo = 1", sql)
        self.assertIn("LIMIT 1", sql)

    def test_mejor_estudiante_sin_resultados_devuelve_mensaje_controlado(self):
        servidor = cargar_servidor("docente")
        with patch.object(servidor, "consultar", side_effect=[
            json.dumps([{"seccion_id": 9, "nombre": "A", "grado": "5to"}]),
            "[]",
        ]):
            resultado = json.loads(servidor.consultar_mejor_estudiante())

        self.assertFalse(resultado["datos_disponibles"])
        self.assertIn("No hay estudiantes", resultado["motivo"])

    def test_estudiante_no_puede_invocar_herramienta_docente(self):
        servidor = cargar_servidor("estudiante")
        self.assertFalse(hasattr(servidor, "consultar_resumen_seccion"))
        with self.assertRaises(RuntimeError):
            cargar_servidor("otro_rol")


if __name__ == "__main__":
    unittest.main()
