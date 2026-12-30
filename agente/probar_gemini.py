"""Prueba una solicitud mínima a Gemini sin imprimir credenciales ni respuesta."""

import os
import sys
from pathlib import Path

from dotenv import load_dotenv
from google import genai
from google.genai import errors, types


load_dotenv(Path(__file__).with_name(".env"))

api_key = os.getenv("GEMINI_API_KEY", "").strip()
if not api_key:
    print("GEMINI_API_KEY no está configurada en agente/.env ni en el entorno.")
    sys.exit(2)

model = os.getenv("MODELO") or "gemini-3.5-flash-lite"
client = genai.Client(api_key=api_key)
try:
    response = client.models.generate_content(
        model=model,
        contents="Responde únicamente: OK",
        config=types.GenerateContentConfig(max_output_tokens=8, temperature=0),
    )
    if not response.text:
        print(f"Gemini respondió sin texto usando el modelo configurado ({model}).")
        sys.exit(1)
    print(f"Conexión Gemini correcta; modelo configurado: {model}.")
except errors.APIError as error:
    print(f"La solicitud Gemini falló con HTTP {error.code}; revisa la clave y el acceso al modelo.")
    sys.exit(1)
except Exception as error:
    print(f"No se pudo completar la prueba Gemini ({type(error).__name__}).")
    sys.exit(1)
finally:
    client.close()
