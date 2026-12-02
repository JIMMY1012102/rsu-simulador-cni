"""Puente FastAPI para Gemini y las herramientas MCP."""
import asyncio, hmac, json, os, sys, traceback
from contextlib import AsyncExitStack
from pathlib import Path
from dotenv import load_dotenv
from fastapi import FastAPI, Header, HTTPException
from google import genai
from google.genai import errors, types
from mcp import ClientSession, StdioServerParameters
from mcp.client.stdio import stdio_client
from pydantic import BaseModel, Field
# Solo proponer_alumnos del Super_Admin puede producir una acción.
from acciones import extraer_accion
from imagenes import mime_de, ruta_segura

load_dotenv(Path(__file__).with_name(".env"))
app=FastAPI(title="Agente IA CNI")
historiales={}
MAX_SESIONES=500
MODELO=os.getenv("MODELO") or "gemini-3.5-flash-lite"
MODELO_FALLBACK=os.getenv("MODELO_FALLBACK")
MODELOS_RESPALDO=os.getenv("MODELOS_RESPALDO")
ERRORES_TRANSITORIOS={429, 500, 502, 503, 504}

class Solicitud(BaseModel):
    sesion: str = Field(min_length=1,max_length=120)
    mensaje: str = Field(min_length=1,max_length=1000)  # Laravel limita: 1000 admin, 500 estudiante
    rol: str
    usuario_id: int

def recortar(historial):
    datos=historial[-11:]
    while datos and datos[0]["role"]!="user": datos.pop(0)
    return datos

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
    if not token or not hmac.compare_digest(x_agente_token or "", token): raise HTTPException(status_code=401,detail="No autorizado")
    if datos.rol not in ("estudiante","admin") or datos.usuario_id<1: raise HTTPException(status_code=403,detail="Rol no autorizado")
    clave=f"{datos.rol}:{datos.usuario_id}:{datos.sesion}"
    historial=recortar(historiales.get(clave,[])+[{"role":"user","parts":[{"text":datos.mensaje}]}])
    try:
        archivo="instrucciones_estudiante.txt" if datos.rol=="estudiante" else "instrucciones_admin.txt"
        instrucciones=Path(__file__).with_name(archivo).read_text(encoding="utf-8")
        entorno=os.environ.copy()
        entorno.update({"AGENTE_ROL":datos.rol,"AGENTE_USUARIO_ID":str(datos.usuario_id)})
        parametros=StdioServerParameters(command=os.getenv("PYTHON_EXECUTABLE", sys.executable),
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
            accion=None
            for _ in range(5):
                llamadas=[p.function_call for p in (respuesta.candidates[0].content.parts if respuesta.candidates else []) if p.function_call]
                if not llamadas: break
                partes=[]
                partes_imagenes=[]
                for llamada in llamadas:
                    resultado=await sesion_mcp.call_tool(llamada.name,llamada.args or {})
                    texto_herramienta="\n".join(c.text for c in resultado.content if hasattr(c,"text"))
                    if datos.rol=="estudiante" and llamada.name=="explicar_pregunta_de_mi_examen":
                        try:
                            respuesta_herramienta=json.loads(texto_herramienta)
                        except (TypeError, json.JSONDecodeError):
                            respuesta_herramienta=None
                        if isinstance(respuesta_herramienta,dict):
                            rutas=respuesta_herramienta.pop("imagenes",[])
                            texto_herramienta=json.dumps(respuesta_herramienta,ensure_ascii=False)
                            for ruta in rutas if isinstance(rutas,list) else []:
                                segura=ruta_segura(ruta)
                                if segura:
                                    try:
                                        datos_imagen=segura.read_bytes()
                                    except OSError:
                                        continue
                                    partes_imagenes.append(types.Part.from_bytes(
                                        data=datos_imagen,mime_type=mime_de(segura)
                                    ))
                    accion=extraer_accion(llamada.name,texto_herramienta,datos.rol) or accion
                    partes.append(types.Part.from_function_response(name=llamada.name,response={"resultado":texto_herramienta}))
                if partes_imagenes:
                    partes_imagenes.insert(0,types.Part.from_text(text=(
                        "Imagen de la pregunta (la primera es el enunciado; las siguientes, alternativas con imagen)."
                    )))
                contenido.extend([
                    respuesta.candidates[0].content,
                    types.Content(role="user",parts=partes+partes_imagenes),
                ])
                try:
                    respuesta=await asyncio.to_thread(generar_con_respaldo,cliente,contenido,configuracion)
                except errors.APIError as error:
                    mensaje_error=str(error).lower()
                    rechaza_mezcla=(
                        bool(partes_imagenes)
                        and ("function response" in mensaje_error or "function_response" in mensaje_error)
                        and ("image" in mensaje_error or "inline" in mensaje_error or "part" in mensaje_error)
                    )
                    if not rechaza_mezcla:
                        raise
                    contenido.pop()
                    contenido.extend([
                        types.Content(role="user",parts=partes),
                        types.Content(role="user",parts=partes_imagenes),
                    ])
                    respuesta=await asyncio.to_thread(generar_con_respaldo,cliente,contenido,configuracion)
            texto=respuesta.text or "No pude completar la consulta. Inténtalo nuevamente."
        historial.append({"role":"model","parts":[{"text":texto}]})
        historiales.pop(clave,None)
        historiales[clave]=recortar(historial)
        while len(historiales)>MAX_SESIONES: historiales.pop(next(iter(historiales)))
        return {"respuesta":texto,"accion":accion} if accion else {"respuesta":texto}
    except Exception:
        print("Error del agente; traceback completo:", flush=True)
        traceback.print_exc()
        return {"respuesta":"Lo siento, no pude consultar la información en este momento. Inténtalo nuevamente en un minuto."}
