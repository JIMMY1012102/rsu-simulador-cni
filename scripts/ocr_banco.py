#!/usr/bin/env python3
"""Extrae texto de imágenes del banco con Tesseract local."""

import argparse
import csv
import re
import time
from pathlib import Path

import pytesseract
from PIL import Image, ImageDraw


GRAFICO_UMBRAL = 0.25
CABECERA = ["codigo", "texto", "confianza", "tiene_grafico", "revisar"]


def normalizar_espacios(texto):
    """Reduce cualquier secuencia de espacios a un espacio simple."""
    return " ".join(texto.split())


def quitar_numero_inicial(texto):
    """Quita el número y separador que encabezan la pregunta."""
    return re.sub(r"^\s*\d+\s*[.)]\s*", "", texto)


def requiere_revision(confianza, texto, tiene_grafico):
    return "si" if confianza < 75 or len(texto) < 20 or tiene_grafico == "si" else "no"


def extraer_lineas(datos):
    """Une palabras OCR por bloque, párrafo y línea, respetando su orden."""
    lineas = {}
    confianzas = []
    cajas = []
    n = len(datos.get("text", []))
    for i in range(n):
        palabra = normalizar_espacios(datos["text"][i])
        try:
            confianza = float(datos["conf"][i])
        except (ValueError, TypeError, IndexError):
            confianza = -1
        if not palabra:
            continue
        clave = tuple(datos[k][i] for k in ("block_num", "par_num", "line_num"))
        lineas.setdefault(clave, []).append(palabra)
        if confianza >= 0:
            confianzas.append(confianza)
        try:
            x, y = int(datos["left"][i]), int(datos["top"][i])
            w, h = int(datos["width"][i]), int(datos["height"][i])
            cajas.append((x, y, x + w, y + h))
        except (ValueError, TypeError, IndexError):
            pass
    texto = " ".join(" ".join(palabras) for palabras in lineas.values())
    texto = normalizar_espacios(quitar_numero_inicial(texto))
    confianza = round(sum(confianzas) / len(confianzas)) if confianzas else 0
    return texto, confianza, cajas


def detectar_grafico(imagen, cajas):
    """Marca si más de la fracción umbral de tinta queda fuera del OCR."""
    gris = imagen.convert("L")
    pixeles = gris.load()
    ancho, alto = gris.size
    mascara = Image.new("1", (ancho, alto), 0)
    dibujo = ImageDraw.Draw(mascara)
    for x1, y1, x2, y2 in cajas:
        dibujo.rectangle((max(0, x1 - 3), max(0, y1 - 3),
                          min(ancho - 1, x2 + 3), min(alto - 1, y2 + 3)), fill=1)
    cubierto = mascara.load()
    oscuros = fuera = 0
    for y in range(alto):
        for x in range(ancho):
            if pixeles[x, y] < 160:
                oscuros += 1
                if not cubierto[x, y]:
                    fuera += 1
    return "si" if oscuros and fuera / oscuros > GRAFICO_UMBRAL else "no"


def procesar(imagen_path):
    with Image.open(imagen_path) as imagen:
        datos = pytesseract.image_to_data(imagen, lang="spa", output_type=pytesseract.Output.DICT)
        texto, confianza, cajas = extraer_lineas(datos)
        grafico = detectar_grafico(imagen, cajas)
    return texto, confianza, grafico, requiere_revision(confianza, texto, grafico)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--carpeta", type=Path, default=Path("storage/app/public/banco"))
    parser.add_argument("--salida", type=Path, default=Path("storage/app/ocr/banco_ocr.csv"))
    parser.add_argument("--codigo", action="append", default=[])
    parser.add_argument("--limite", type=int)
    args = parser.parse_args()
    inicio = time.monotonic()
    imagenes = sorted(args.carpeta.glob("*.png"), key=lambda p: p.name.lower())
    if args.codigo:
        codigos = set(args.codigo)
        imagenes = [p for p in imagenes if p.stem in codigos]
    if args.limite is not None:
        imagenes = imagenes[:max(0, args.limite)]
    args.salida.parent.mkdir(parents=True, exist_ok=True)
    filas = []
    for path in imagenes:
        try:
            texto, confianza, grafico, revisar = procesar(path)
        except Exception as error:
            print(f"Error en {path.stem}: {error}")
            texto, confianza, grafico, revisar = "", 0, "no", "si"
        filas.append([path.stem, texto, confianza, grafico, revisar])
    with args.salida.open("w", encoding="utf-8-sig", newline="") as archivo:
        escritor = csv.writer(archivo)
        escritor.writerow(CABECERA)
        escritor.writerows(filas)
    print(f"total: {len(filas)}")
    print(f"con gráfico: {sum(f[3] == 'si' for f in filas)}")
    print(f"a revisar: {sum(f[4] == 'si' for f in filas)}")
    print(f"tiempo: {time.monotonic() - inicio:.2f} s")


if __name__ == "__main__":
    main()
