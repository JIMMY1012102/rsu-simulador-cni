"""Acciones que el copiloto puede PROPONER. Nunca ejecuta escrituras:
Laravel guarda la propuesta, la revalida y la crea solo si el administrador confirma."""
import json
import re

TIPO_CREAR_ALUMNO = "crear_alumno"


def normalizar_alumno(dni, apellidos, nombres, grado, seccion) -> tuple[dict | None, str | None]:
    """Limpia campos y aplica las mismas restricciones de entrada que Laravel."""
    datos = {
        "dni": dni,
        "apellidos": apellidos,
        "nombres": nombres,
        "grado": grado,
        "seccion": seccion,
    }
    datos = {clave: " ".join(str(valor).split()) for clave, valor in datos.items()}
    if not re.fullmatch(r"\d{8}", datos["dni"]):
        return None, "El DNI debe contener exactamente 8 dígitos. Conserva los ceros iniciales."
    for campo, etiqueta in (("apellidos", "Los apellidos"), ("nombres", "Los nombres")):
        valor = datos[campo]
        if not valor:
            return None, f"{etiqueta} son obligatorios."
        if len(valor) > 100:
            return None, f"{etiqueta} no pueden superar 100 caracteres."
        if not any(letra.isalpha() for letra in valor):
            return None, f"{etiqueta} deben contener al menos una letra."
    if not datos["grado"]:
        return None, "El grado es obligatorio."
    if len(datos["grado"]) > 20:
        return None, "El grado no puede superar 20 caracteres."
    if not datos["seccion"]:
        return None, "La sección es obligatoria."
    if len(datos["seccion"]) > 10:
        return None, "La sección no puede superar 10 caracteres."
    return datos, None


def extraer_accion(herramienta: str, texto: str, rol: str) -> dict | None:
    """Solo permite que la herramienta administrativa produzca una propuesta reconocida."""
    if rol != "admin" or herramienta != "proponer_alumno":
        return None
    try:
        resultado = json.loads(texto)
    except (TypeError, ValueError):
        return None
    propuesta = resultado.get("propuesta") if isinstance(resultado, dict) else None
    if isinstance(propuesta, dict) and propuesta.get("tipo") == TIPO_CREAR_ALUMNO:
        return propuesta
    return None
