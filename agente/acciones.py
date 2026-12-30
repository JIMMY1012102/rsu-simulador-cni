"""Acciones que el copiloto puede PROPONER. Nunca ejecuta escrituras:
Laravel guarda la propuesta, la revalida y la crea solo si el administrador confirma."""
import json
import re

TIPO_CREAR_ALUMNOS = "crear_alumnos"
MAX_ALUMNOS = 7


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


def parsear_alumnos(texto: str) -> tuple[list[tuple[int, dict]], list[str]]:
    """Convierte líneas de alumnos en datos limpios y conserva su número de origen."""
    lineas = [linea.strip() for linea in str(texto or "").splitlines() if linea.strip()]
    if not lineas:
        return [], ["Indica al menos un alumno: DNI; apellidos; nombres; grado; sección."]
    if len(lineas) > MAX_ALUMNOS:
        return [], [f"Máximo {MAX_ALUMNOS} alumnos por mensaje. Para más, usa la importación por Excel."]

    alumnos, errores = [], []
    for numero, linea in enumerate(lineas, start=1):
        separador = ";" if ";" in linea else ("\t" if "\t" in linea else ",")
        partes = [parte.strip() for parte in linea.split(separador)]
        if len(partes) != 5:
            errores.append(f"Alumno {numero}: se esperaban 5 datos (DNI; apellidos; nombres; grado; sección) y llegaron {len(partes)}.")
            continue
        datos, error = normalizar_alumno(*partes)
        if error:
            errores.append(f"Alumno {numero}: {error}")
            continue
        alumnos.append((numero, datos))

    # El agente detecta duplicados internos antes de presentar un lote parcial.
    vistos = {}
    for numero, datos in alumnos:
        claves = (
            ("dni", datos["dni"]),
            ("persona", datos["nombres"].lower(), datos["apellidos"].lower(), datos["grado"].lower(), datos["seccion"].lower()),
        )
        for clave in claves:
            if clave in vistos:
                errores.append(f"Alumno {numero}: está repetido en la lista (igual al alumno {vistos[clave]}).")
            else:
                vistos[clave] = numero
    return alumnos, errores


def extraer_accion(herramienta: str, texto: str, rol: str) -> dict | None:
    """Solo permite que la herramienta administrativa produzca una propuesta reconocida."""
    if rol != "admin" or herramienta != "proponer_alumnos":
        return None
    try:
        resultado = json.loads(texto)
    except (TypeError, ValueError):
        return None
    propuesta = resultado.get("propuesta") if isinstance(resultado, dict) else None
    if isinstance(propuesta, dict) and propuesta.get("tipo") == TIPO_CREAR_ALUMNOS and isinstance(propuesta.get("datos"), list):
        return propuesta
    return None
