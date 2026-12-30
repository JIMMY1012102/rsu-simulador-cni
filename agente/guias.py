"""Búsqueda local de guías para orientar al Super_Admin sin ejecutar cambios."""

import functools
import json
import re
import unicodedata
from pathlib import Path

RUTA_GUIAS = Path(__file__).with_name("guias_admin.json")


def normalizar(texto: str) -> str:
    """Normaliza consultas para comparar frases con y sin tildes o signos."""
    descompuesto = unicodedata.normalize("NFKD", texto.lower())
    sin_marcas = "".join(
        caracter for caracter in descompuesto
        if not unicodedata.combining(caracter)
    )
    sin_signos = re.sub(r"[¿?¡!.,:;«»\"'()]", " ", sin_marcas)
    return " ".join(sin_signos.split())


@functools.lru_cache(maxsize=1)
def cargar_guias() -> list[dict]:
    """Carga una sola vez las guías editables separadas del servidor."""
    with RUTA_GUIAS.open(encoding="utf-8") as archivo:
        return json.load(archivo)["procesos"]


def _procesos_disponibles() -> list[dict]:
    """Resume las guías para consultas vacías o sin coincidencia."""
    return [
        {"id": proceso["id"], "titulo": proceso["titulo"], "disponible": proceso["disponible"]}
        for proceso in cargar_guias()
    ]


def buscar_guia(consulta: str) -> dict:
    """Busca primero IDs y errores, luego la frase más específica."""
    texto = normalizar(consulta)
    procesos = cargar_guias()
    disponibles = _procesos_disponibles()
    if not texto:
        return {"procesos_disponibles": disponibles}

    for proceso in procesos:
        if texto == normalizar(proceso["id"]):
            return {"guia": proceso}

    for proceso in procesos:
        for error in proceso["errores"]:
            if normalizar(error["mensaje"]) in texto:
                return {"guia": proceso, "error_detectado": error}

    coincidencias = []
    for proceso in procesos:
        frases = [proceso["titulo"], *proceso["alias"]]
        for frase in frases:
            frase_normalizada = normalizar(frase)
            if frase_normalizada and frase_normalizada in texto:
                coincidencias.append((len(frase_normalizada), proceso))
    if coincidencias:
        return {"guia": max(coincidencias, key=lambda item: item[0])[1]}

    return {"sin_coincidencia": True, "procesos_disponibles": disponibles}
