"""Resolución segura de imágenes del banco para el agente local."""

from pathlib import Path


RAIZ_LARAVEL = Path(__file__).resolve().parent.parent
CARPETA_BANCO = RAIZ_LARAVEL / "storage" / "app" / "public" / "banco"
EXTENSIONES_PERMITIDAS = {".png", ".jpg", ".jpeg", ".webp"}
TAMANO_MAXIMO = 2 * 1024 * 1024


def ruta_segura(ruta_bd: str | None) -> Path | None:
    """Resuelve una ruta conocida del banco y rechaza escapes del directorio."""
    if not ruta_bd or not isinstance(ruta_bd, str):
        return None

    partes = ruta_bd.replace("\\", "/").split("/")
    if len(partes) < 3 or partes[0] != "storage" or partes[1] != "banco":
        return None
    relativa = Path(*partes[2:])
    if relativa.suffix.lower() not in EXTENSIONES_PERMITIDAS:
        return None

    try:
        base = CARPETA_BANCO.resolve()
        candidata = (base / relativa).resolve()
        candidata.relative_to(base)
        if not candidata.is_file() or candidata.stat().st_size > TAMANO_MAXIMO:
            return None
    except (OSError, RuntimeError, ValueError):
        return None
    return candidata


def mime_de(path: Path) -> str:
    """Devuelve el MIME asociado a una extensión de imagen permitida."""
    return {
        ".png": "image/png",
        ".jpg": "image/jpeg",
        ".jpeg": "image/jpeg",
        ".webp": "image/webp",
    }.get(Path(path).suffix.lower(), "application/octet-stream")
