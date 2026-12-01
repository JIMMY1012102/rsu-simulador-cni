"""Puente FastAPI para Gemini y las herramientas MCP."""
import asyncio, os, re, traceback, unicodedata
from contextlib import AsyncExitStack
from pathlib import Path
from dotenv import load_dotenv
from fastapi import FastAPI, Header, HTTPException
from google import genai
from google.genai import errors, types
from mcp import ClientSession, StdioServerParameters
from mcp.client.stdio import stdio_client
from pydantic import BaseModel, Field, model_validator

load_dotenv(Path(__file__).with_name(".env"))
app=FastAPI(title="Agente IA CNI")
historiales={}
MODELO=os.getenv("MODELO") or "gemini-3.5-flash-lite"
MODELO_FALLBACK=os.getenv("MODELO_FALLBACK")
MODELOS_RESPALDO=os.getenv("MODELOS_RESPALDO")
ERRORES_TRANSITORIOS={429, 500, 502, 503, 504}

class Solicitud(BaseModel):
    sesion: str = Field(min_length=1,max_length=120)
    mensaje: str = Field(min_length=1,max_length=2000)
    rol: str
    usuario_id: int

    @model_validator(mode="after")
    def validar_limite_por_rol(self):
        if self.rol in ("estudiante", "admin") and len(self.mensaje) > 500:
            raise ValueError("El mensaje no puede superar 500 caracteres para este rol.")
        return self

def recortar(historial):
    datos=historial[-11:]
    while datos and datos[0]["role"]!="user": datos.pop(0)
    return datos

def consulta_docente_admitida(mensaje: str, tiene_historial_docente: bool = False) -> bool:
    """Filtro determinista para mantener a Davis en el ámbito docente."""
    normalizado = unicodedata.normalize("NFD", mensaje.casefold())
    normalizado = "".join(caracter for caracter in normalizado if unicodedata.category(caracter) != "Mn")
    # Solo seguimientos breves que hacen referencia a resultados ya tratados.
    referencia_contextual = re.search(
        r"\b(eso|ese|esa|esto|estos|estas|lo anterior|de todos|el grupo|la seccion|"
        r"el promedio|el area|el curso|los resultados|las notas|los puntajes|"
        r"mejor|peor|mayor|menor|mas bajo|mas alto)\b",
        normalizado,
    )
    if tiene_historial_docente and len(normalizado.split()) <= 14 and referencia_contextual:
        return True
    temas_docentes = (
        r"estudiant", r"alumn", r"seccion", r"simulacr", r"evaluaci", r"calificaci",
        r"puntaj", r"promedi", r"rendimient", r"resultado", r"desempeno", r"evolucion",
        r"area", r"asignatura", r"materia", r"curso", r"examen", r"prueba", r"aciert",
        r"nota", r"pregunta", r"aprendiz", r"ensen", r"pedagog", r"docent", r"profesor",
        r"clase", r"aula", r"actividad", r"reforz", r"estrateg", r"didactic", r"lectura",
        r"matematic", r"ciencia", r"ingles", r"grupo", r"tema", r"competencia", r"simulacion",
    )
    return any(re.search(rf"\b{tema}", normalizado) for tema in temas_docentes)

def obtener_modelos_respaldo():
    if MODELOS_RESPALDO is not None:
        candidatos=MODELOS_RESPALDO.split(",")
    elif MODELO_FALLBACK:
        candidatos=[MODELO_FALLBACK]
    else:
        candidatos=["gemini-3.6-flash","gemini-3.5-flash"]
    modelos=[]
    for candidato in candidatos:
        nombre=candidato.strip()
        if nombre and nombre not in modelos and nombre != MODELO:
            modelos.append(nombre)
    return modelos

def generar_con_respaldo(cliente, contenido, configuracion):
    modelos=[MODELO]+obtener_modelos_respaldo()
    ultimo_error=None
    for indice, modelo in enumerate(modelos):
        try:
            return cliente.models.generate_content(
                model=modelo, contents=contenido, config=configuracion
            )
        except errors.APIError as error:
            if error.code not in ERRORES_TRANSITORIOS:
                raise
            ultimo_error=error
            if indice < len(modelos)-1:
                siguiente=modelos[indice+1]
                print(
                    f"Gemini modelo {modelo} no disponible (HTTP {error.code}); "
                    f"probando respaldo {siguiente}.",
                    flush=True,
                )
    raise ultimo_error

@app.post("/chat")
async def chat(datos: Solicitud, x_agente_token: str|None=Header(default=None)):
    token=os.getenv("AGENTE_TOKEN","")
    if not token or x_agente_token!=token: raise HTTPException(status_code=401,detail="No autorizado")
    if datos.rol not in ("estudiante", "docente", "admin") or datos.usuario_id < 1:
        raise HTTPException(status_code=403, detail="Rol no autorizado")
    clave=f"{datos.rol}:{datos.usuario_id}:{datos.sesion}"
    if datos.rol == "docente" and not consulta_docente_admitida(
        datos.mensaje, tiene_historial_docente=bool(historiales.get(clave))
    ):
        return {
            "respuesta": (
                "Soy Davis, el asistente docente de Refuerzo CNI. Puedo ayudarte con "
                "resultados académicos de tu sección o con estrategias pedagógicas. "
                "No respondo consultas ajenas a esos temas."
            )
        }
    historial=historiales.setdefault(clave,[])
    historial.append({"role":"user","parts":[{"text":datos.mensaje}]})
    historial=recortar(historial)
    try:
        archivos_instrucciones = {
            "estudiante": "instrucciones_estudiante.txt",
            "docente": "instrucciones_docente.txt",
            "admin": "instrucciones_admin.txt",
        }
        archivo = archivos_instrucciones[datos.rol]
        instrucciones=Path(__file__).with_name(archivo).read_text(encoding="utf-8")
        variables_mcp = (
            "PATH", "SYSTEMROOT", "WINDIR", "TEMP", "TMP", "PYTHONPATH",
            "DB_HOST", "DB_PORT", "DB_USER", "DB_PASSWORD", "DB_NAME",
        )
        entorno = {nombre: os.environ[nombre] for nombre in variables_mcp if nombre in os.environ}
        entorno.update({"AGENTE_ROL": datos.rol, "AGENTE_USUARIO_ID": str(datos.usuario_id)})
        parametros=StdioServerParameters(command=os.getenv("PYTHON_EXECUTABLE","python"),
            args=[str(Path(__file__).with_name("servidor_mcp.py"))],env=entorno)
        cliente=genai.Client(api_key=os.environ["GEMINI_API_KEY"])
        async with AsyncExitStack() as pila:
            lector,escritor=await pila.enter_async_context(stdio_client(parametros))
            sesion_mcp=await pila.enter_async_context(ClientSession(lector,escritor))
            await sesion_mcp.initialize()
            disponibles=await sesion_mcp.list_tools()
            declaraciones=[types.FunctionDeclaration(name=h.name,description=h.description or "",parameters=h.inputSchema) for h in disponibles.tools]
            herramienta_mcp=types.Tool(function_declarations=declaraciones)
            contenido=[types.Content(role=m["role"],parts=[types.Part.from_text(text=p["text"]) for p in m["parts"]]) for m in historial]
            configuracion=types.GenerateContentConfig(system_instruction=instrucciones,tools=[herramienta_mcp],temperature=0.2)
            respuesta=await asyncio.to_thread(generar_con_respaldo,cliente,contenido,configuracion)
            texto = None
            for _ in range(3):
                llamadas=[p.function_call for p in (respuesta.candidates[0].content.parts if respuesta.candidates else []) if p.function_call]
                if not llamadas:
                    texto = respuesta.text
                    break
                if len(llamadas) > 4:
                    texto = "La consulta requiere demasiadas operaciones. Reformúlala con una pregunta más concreta."
                    break
                partes=[]
                for llamada in llamadas:
                    resultado=await sesion_mcp.call_tool(llamada.name,llamada.args or {})
                    if resultado.isError:
                        raise RuntimeError("La herramienta MCP no pudo completar la consulta.")
                    partes.append(types.Part.from_function_response(name=llamada.name,response={"resultado":"\n".join(c.text for c in resultado.content if hasattr(c,"text"))}))
                contenido.extend([respuesta.candidates[0].content,types.Content(role="user",parts=partes)])
                respuesta=await asyncio.to_thread(generar_con_respaldo,cliente,contenido,configuracion)
            texto = texto or "No pude completar la consulta. Inténtalo nuevamente."
        historial.append({"role":"model","parts":[{"text":texto}]})
        historiales[clave]=recortar(historial)
        return {"respuesta":texto}
    except Exception:
        print("Error del agente; traceback completo:", flush=True)
        traceback.print_exc()
        return {"respuesta":"Lo siento, no pude consultar la información en este momento. Inténtalo nuevamente en un minuto."}
