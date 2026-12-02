"""Puente FastAPI para Gemini y las herramientas MCP."""
import asyncio, hmac, json, os, re, sys, traceback, unicodedata
from contextlib import AsyncExitStack
from decimal import Decimal, InvalidOperation
from pathlib import Path
from dotenv import load_dotenv
from fastapi import FastAPI, Header, HTTPException
from google import genai
from google.genai import errors, types
from mcp import ClientSession, StdioServerParameters
from mcp.client.stdio import stdio_client
from pydantic import BaseModel, Field, model_validator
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

    @model_validator(mode="after")
    def validar_limite_por_rol(self):
        if self.rol != "admin" and len(self.mensaje) > 500:
            raise ValueError("El mensaje no puede superar 500 caracteres para este rol.")
        return self

def recortar(historial):
    datos=historial[-11:]
    while datos and datos[0]["role"]!="user": datos.pop(0)
    return datos

def normalizar_texto_docente(mensaje: str) -> str:
    normalizado = unicodedata.normalize("NFD", mensaje.casefold())
    return "".join(caracter for caracter in normalizado if unicodedata.category(caracter) != "Mn")

def consulta_docente_admitida(mensaje: str, tiene_historial_docente: bool = False) -> bool:
    """Filtro determinista para mantener a Davis en el ámbito docente."""
    normalizado = normalizar_texto_docente(mensaje)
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
        r"estudiant", r"alumn", r"seccion", r"simulacr", r"simulad", r"evaluaci", r"calificaci",
        r"puntaj", r"promedi", r"rendimient", r"resultado", r"desempeno", r"evolucion",
        r"area", r"asignatura", r"materia", r"curso", r"examen", r"prueba", r"aciert",
        r"nota", r"pregunta", r"aprendiz", r"ensen", r"pedagog", r"docent", r"profesor",
        r"clase", r"aula", r"actividad", r"reforz", r"estrateg", r"didactic", r"lectura",
        r"matematic", r"ciencia", r"ingles", r"grupo", r"tema", r"competencia", r"simulacion",
    )
    return any(re.search(rf"\b{tema}", normalizado) for tema in temas_docentes)

def clasificar_consulta_docente(mensaje: str):
    """Enruta preguntas de datos inequívocas a una herramienta MCP fija y acotada."""
    texto = normalizar_texto_docente(mensaje)
    pregunta_por_estudiante = re.search(r"\b(alumn[oa]s?|estudiantes?)\b", texto)
    pregunta_por_area = re.search(
        r"\b(area|curso|asignatura|matematica|ingles|lenguaje|razonamiento)\b", texto
    )
    pregunta_por_puntaje = re.search(r"\b(puntaj|nota|resultado|rendimiento)\w*\b", texto)

    if pregunta_por_estudiante and pregunta_por_area and pregunta_por_puntaje:
        marcador = re.search(r"\b(?:alumn[oa]s?|estudiantes?)\b", texto)
        despues = texto[marcador.end():] if marcador else ""
        nombre = re.split(r"\b(?:que|cual|como|en|para|con|de|tiene|obtuvo)\b", despues, maxsplit=1)[0]
        nombre = re.sub(r"[^\w\s-]", " ", nombre).strip()
        area = ""
        match_area = re.search(r"\ben\s+(?:(?:el|la)\s+)?(?:area\s+de\s+)?(.+)$", texto)
        if match_area:
            area = re.sub(r"[^\w\s-]", " ", match_area.group(1)).strip()
            areas_conocidas = (
                ("habilidad matematica", "Habilidad Matemática"),
                ("razonamiento verbal", "Razonamiento Verbal"),
                ("ingles", "Inglés"),
                ("lenguaje", "Lenguaje"),
            )
            for patron, nombre_area in areas_conocidas:
                if patron in area:
                    area = nombre_area
                    break
        if len(nombre) >= 2 and len(area) >= 2:
            return "consultar_resultado_estudiante_area", {"estudiante": nombre, "area": area}

    if re.search(r"\bsimul(?:acro|ador)s?\b", texto) and re.search(
        r"\b(rind|realiz|particip|quien|cuales|nombres?)\w*\b", texto
    ):
        match_simulacro = re.search(r"\bsimul(?:acro|ador)s?\s+(.+)$", texto)
        if match_simulacro:
            resto = match_simulacro.group(1)
            numeros = re.findall(r"\b\d+\b", resto)
            if numeros:
                nombre_simulacro = numeros[-1]
            else:
                nombre_simulacro = re.split(
                    r"\b(?:en|de|para)\s+(?:mi|la|tu)?\s*seccion\b|[?!.,;]",
                    resto, maxsplit=1,
                )[0].strip()
            if len(nombre_simulacro) >= 2 or nombre_simulacro.isdigit():
                return "consultar_estudiantes_por_simulacro", {"simulacro": nombre_simulacro}

    pide_nombres = re.search(r"\b(nombres?|lista|quienes|cuales)\b", texto)
    verifica_membresia = re.search(r"\b(pertenec|coincid|asignad|figuran|estan)\w*\b", texto)
    es_consulta_seccion = re.search(r"\b(seccion|salon|grupo|activos?)\b", texto)
    if pregunta_por_estudiante and ((pide_nombres and es_consulta_seccion) or verifica_membresia):
        return "consultar_estudiantes_activos_seccion", {}

    mayor_puntaje = re.search(r"\b(mayor|maxim|mas alto|mejor)\w*\b", texto) and pregunta_por_puntaje
    if mayor_puntaje and (pregunta_por_estudiante or re.search(r"\bquien\b", texto)):
        return "consultar_mayor_puntaje_simulacro", {}

    mayor_promedio = re.search(r"\b(mayor|maxim|mas alto|mejor)\w*\b", texto)
    if mayor_promedio and re.search(r"\bpromedi\w*\b", texto) and pregunta_por_estudiante:
        return "consultar_mejor_estudiante", {}

    if pregunta_por_area and re.search(r"\b(mejor|peor|mayor|menor|promedi|rendimiento|bajo|alto)\w*\b", texto):
        return "consultar_rendimiento_por_area", {"limite": 20}

    if re.search(r"\b(evolucion|cambio|mejorando|empeorando|tendencia)\w*\b", texto):
        return "consultar_evolucion_seccion", {"limite": 10}

    if re.search(r"\b(simul(?:acro|ador)s?|intentos?|evaluaciones?)\b", texto) and re.search(
        r"\b(cuant|cantidad|total|resultad)\w*\b", texto
    ):
        return "consultar_resumen_seccion", {}

    if re.search(r"\b(estudiant|alumn|promedi|seccion|simulacr|resultad|puntaj|calificaci)\w*\b", texto):
        return "consultar_resumen_seccion", {}
    return None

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

def _numero_breve(valor):
    try:
        return format(Decimal(str(valor)), ".2f")
    except (InvalidOperation, TypeError, ValueError):
        return str(valor)

def formatear_respuesta_docente(herramienta: str, contenido: str):
    """Redacta respuestas factuales cortas únicamente desde datos MCP estructurados."""
    try:
        datos = json.loads(contenido)
    except (TypeError, json.JSONDecodeError):
        return None

    if isinstance(datos, dict) and datos.get("datos_disponibles") is False:
        motivos = {
            "consultar_estudiantes_activos_seccion": "No hay estudiantes activos en tu sección.",
            "consultar_estudiantes_por_simulacro": "No encontré estudiantes que hayan rendido ese simulacro en tu sección.",
            "consultar_resultado_estudiante_area": "No encontré un resultado calificado para ese estudiante y área en tu sección.",
            "consultar_mayor_puntaje_simulacro": "No hay simulacros calificados disponibles en tu sección.",
            "consultar_mejor_estudiante": "No hay simulacros calificados disponibles en tu sección.",
            "consultar_resumen_seccion": "No hay una sección activa asignada a tu cuenta.",
        }
        return motivos.get(herramienta, "No hay datos disponibles para esa consulta en tu sección.")

    if herramienta == "consultar_resumen_seccion" and isinstance(datos, dict):
        activos = int(datos.get("estudiantes_activos") or 0)
        intentos = int(datos.get("evaluaciones_calificadas") or 0)
        simulacros = int(datos.get("simulacros_con_resultados") or 0)
        con_resultados = int(datos.get("estudiantes_con_resultado") or 0)
        respuesta = (
            f"Tu sección tiene {activos} estudiantes activos, {con_resultados} con resultados, "
            f"{intentos} intentos calificados y {simulacros} simulacros con resultados."
        )
        promedio = datos.get("promedio_puntaje")
        if promedio is not None:
            respuesta += f" El promedio es {_numero_breve(promedio)} puntos."
        return respuesta

    if herramienta == "consultar_estudiantes_activos_seccion" and isinstance(datos, dict):
        estudiantes = datos.get("estudiantes") or []
        total = int(datos.get("total_estudiantes_activos") or 0)
        if total == 0:
            return "No hay estudiantes activos en tu sección."
        nombres = [f"{f.get('nombres', '').strip()} {f.get('apellidos', '').strip()}".strip() for f in estudiantes]
        cantidad = "estudiante activo" if total == 1 else "estudiantes activos"
        respuesta = f"Hay {total} {cantidad}: {', '.join(nombres)}."
        if datos.get("lista_limitada"):
            respuesta += " La lista está limitada a los primeros 50."
        return respuesta

    if herramienta == "consultar_estudiantes_por_simulacro" and isinstance(datos, dict):
        simulacros = datos.get("simulacros") or {}
        if not simulacros:
            return "No encontré estudiantes que hayan rendido ese simulacro en tu sección."
        if len(simulacros) > 1:
            return "Encontré varios simulacros que coinciden: " + ", ".join(simulacros) + ". Indica el nombre completo del simulacro."
        nombre, grupo = next(iter(simulacros.items()))
        estudiantes = grupo.get("estudiantes") or []
        lista = ", ".join(
            f"{f.get('nombres', '').strip()} {f.get('apellidos', '').strip()}".strip()
            for f in estudiantes
        )
        respuesta = f"En {nombre} rindieron {int(grupo.get('total_estudiantes') or 0)} estudiantes: {lista}."
        if grupo.get("lista_limitada"):
            respuesta += " La lista está limitada a los primeros 100."
        return respuesta

    if herramienta == "consultar_resultado_estudiante_area" and isinstance(datos, dict):
        resultados = datos.get("resultados") or []
        if not resultados:
            return "No encontré un resultado calificado para ese estudiante y área en tu sección."
        if len(resultados) > 1:
            return "Encontré varios estudiantes con ese nombre; indícame el nombre completo."
        fila = resultados[0]
        nombre = f"{fila.get('nombres', '').strip()} {fila.get('apellidos', '').strip()}".strip()
        respuesta = (
            f"El resultado más reciente de {nombre} en {fila.get('area')} es "
            f"{_numero_breve(fila.get('puntaje'))} puntos ({_numero_breve(fila.get('porcentaje'))}% de acierto)."
        )
        if fila.get("simulacro"):
            respuesta += f" Simulacro: {fila['simulacro']}."
        return respuesta

    if herramienta == "consultar_mayor_puntaje_simulacro" and isinstance(datos, dict):
        empates = datos.get("empates") or []
        if not empates:
            return "No hay simulacros calificados disponibles en tu sección."
        fila = empates[0]
        puntaje = _numero_breve(fila.get("puntaje_maximo"))
        nombres = [f"{f.get('nombres', '').strip()} {f.get('apellidos', '').strip()}".strip() for f in empates]
        if len(nombres) > 1:
            return f"El puntaje máximo es {puntaje}; empataron {', '.join(nombres)}."
        return f"El puntaje máximo es {puntaje}, obtenido por {nombres[0]}."

    if herramienta == "consultar_mejor_estudiante" and isinstance(datos, dict):
        nombre = f"{datos.get('nombres', '').strip()} {datos.get('apellidos', '').strip()}".strip()
        return (
            f"El mayor promedio de puntaje en simulacros calificados es de {nombre}: "
            f"{_numero_breve(datos.get('promedio_puntaje'))} puntos."
        )

    if herramienta == "consultar_rendimiento_por_area" and isinstance(datos, list):
        if not datos:
            return "No hay resultados por área para tu sección."
        maximo = max(Decimal(str(fila["promedio_porcentaje"])) for fila in datos)
        minimo = min(Decimal(str(fila["promedio_porcentaje"])) for fila in datos)
        mejores = sorted(fila["area"] for fila in datos if Decimal(str(fila["promedio_porcentaje"])) == maximo)
        menores = sorted(fila["area"] for fila in datos if Decimal(str(fila["promedio_porcentaje"])) == minimo)
        mas_alto = ", ".join(mejores)
        mas_bajo = ", ".join(menores)
        return f"Mayor promedio porcentual: {mas_alto} ({_numero_breve(maximo)}%). Menor: {mas_bajo} ({_numero_breve(minimo)}%)."

    if herramienta == "consultar_resultados_simulacro" and isinstance(datos, list):
        if not datos:
            return "No hay simulacros con resultados calificados en tu sección."
        primero = datos[0]
        return (
            f"Hay resultados de {len(datos)} simulacros en la consulta. El más reciente es "
            f"{primero.get('simulacro')}, con {int(primero.get('intentos_calificados') or 0)} intentos "
            f"y promedio de {_numero_breve(primero.get('promedio_puntaje'))} puntos."
        )

    if herramienta == "consultar_evolucion_seccion" and isinstance(datos, list):
        if not datos:
            return "No hay fechas con resultados calificados para mostrar la evolución."
        reciente = datos[0]
        if len(datos) == 1:
            return f"El {reciente.get('fecha')}, el promedio fue {_numero_breve(reciente.get('promedio_puntaje'))} puntos."
        antiguo = datos[-1]
        return (
            f"El promedio pasó de {_numero_breve(antiguo.get('promedio_puntaje'))} puntos el {antiguo.get('fecha')} "
            f"a {_numero_breve(reciente.get('promedio_puntaje'))} el {reciente.get('fecha')}."
        )

    return None

@app.post("/chat")
async def chat(datos: Solicitud, x_agente_token: str|None=Header(default=None)):
    token=os.getenv("AGENTE_TOKEN","")
    if not token or not hmac.compare_digest(x_agente_token or "", token): raise HTTPException(status_code=401,detail="No autorizado")
    if datos.rol not in ("estudiante","docente","admin") or datos.usuario_id<1: raise HTTPException(status_code=403,detail="Rol no autorizado")
    clave=f"{datos.rol}:{datos.usuario_id}:{datos.sesion}"
    if datos.rol == "docente" and not consulta_docente_admitida(
        datos.mensaje, tiene_historial_docente=bool(historiales.get(clave))
    ):
        return {"respuesta": "Soy Davis, el asistente docente de Refuerzo CNI. Puedo ayudarte con resultados académicos de tu sección o con estrategias pedagógicas. No respondo consultas ajenas a esos temas."}
    historial=recortar(historiales.get(clave,[])+[{"role":"user","parts":[{"text":datos.mensaje}]}])
    try:
        archivos_instrucciones = {
            "estudiante": "instrucciones_estudiante.txt",
            "docente": "instrucciones_docente.txt",
            "admin": "instrucciones_admin.txt",
        }
        archivo = archivos_instrucciones[datos.rol]
        instrucciones=Path(__file__).with_name(archivo).read_text(encoding="utf-8")
        variables_mcp=("PATH","SYSTEMROOT","WINDIR","TEMP","TMP","PYTHONPATH","DB_HOST","DB_PORT","DB_USER","DB_PASSWORD","DB_NAME")
        entorno={nombre:os.environ[nombre] for nombre in variables_mcp if nombre in os.environ}
        entorno.update({"AGENTE_ROL":datos.rol,"AGENTE_USUARIO_ID":str(datos.usuario_id)})
        parametros=StdioServerParameters(command=os.getenv("PYTHON_EXECUTABLE", sys.executable),
            args=[str(Path(__file__).with_name("servidor_mcp.py"))],env=entorno)
        async with AsyncExitStack() as stack:
            lector, escritor = await stack.enter_async_context(stdio_client(parametros))
            sesion_mcp = await stack.enter_async_context(ClientSession(lector, escritor))
            await sesion_mcp.initialize()
            if datos.rol == "docente":
                consulta_directa = clasificar_consulta_docente(datos.mensaje)
                if consulta_directa:
                    nombre_herramienta, argumentos = consulta_directa
                    resultado_directo = await sesion_mcp.call_tool(nombre_herramienta, argumentos)
                    if resultado_directo.isError:
                        raise RuntimeError("La herramienta MCP no pudo completar la consulta.")
                    contenido_directo = "\n".join(
                        c.text for c in resultado_directo.content if hasattr(c, "text")
                    )
                    texto_directo = formatear_respuesta_docente(nombre_herramienta, contenido_directo)
                    if texto_directo is not None:
                        historial.append({"role":"model","parts":[{"text":texto_directo}]})
                        historiales[clave]=recortar(historial)
                        return {"respuesta":texto_directo}
            disponibles=await sesion_mcp.list_tools()
            declaraciones=[types.FunctionDeclaration(name=h.name,description=h.description or "",parameters=h.inputSchema) for h in disponibles.tools]
            herramienta_mcp=types.Tool(function_declarations=declaraciones)
            contenido=[types.Content(role=m["role"],parts=[types.Part.from_text(text=p["text"]) for p in m["parts"]]) for m in historial]
            configuracion=types.GenerateContentConfig(system_instruction=instrucciones,tools=[herramienta_mcp],temperature=0.2)
            cliente=genai.Client(api_key=os.environ["GEMINI_API_KEY"])
            respuesta=await asyncio.to_thread(generar_con_respaldo,cliente,contenido,configuracion)
            accion=None
            texto=None
            for _ in range(5):
                llamadas=[p.function_call for p in (respuesta.candidates[0].content.parts if respuesta.candidates else []) if p.function_call]
                if not llamadas:
                    texto = respuesta.text
                    break
                if len(llamadas) > 4:
                    texto = "La consulta requiere demasiadas operaciones. Reformúlala con una pregunta más concreta."
                    break
                partes=[]
                partes_imagenes=[]
                for llamada in llamadas:
                    resultado=await sesion_mcp.call_tool(llamada.name,llamada.args or {})
                    if resultado.isError:
                        raise RuntimeError("La herramienta MCP no pudo completar la consulta.")
                    texto_herramienta="\n".join(c.text for c in resultado.content if hasattr(c,"text"))
                    if datos.rol == "docente" and len(llamadas) == 1:
                        texto = formatear_respuesta_docente(llamada.name, texto_herramienta)
                        if texto is not None:
                            break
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
                if texto is not None:
                    break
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
            texto=texto or respuesta.text or "No pude completar la consulta. Inténtalo nuevamente."
        historial.append({"role":"model","parts":[{"text":texto}]})
        historiales.pop(clave,None)
        historiales[clave]=recortar(historial)
        while len(historiales)>MAX_SESIONES: historiales.pop(next(iter(historiales)))
        return {"respuesta":texto,"accion":accion} if accion else {"respuesta":texto}
    except Exception:
        print("Error del agente; traceback completo:", flush=True)
        traceback.print_exc()
        return {"respuesta":"Lo siento, no pude consultar la información en este momento. Inténtalo nuevamente en un minuto."}
