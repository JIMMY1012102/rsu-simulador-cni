@php
    $usuarioAsistente = auth('web')->user();
    $codigoAreaAsistente = $usuarioAsistente?->areaPostulacion?->codigo;
    $mascotaAsistente = config('panel_alumno.areas.'.$codigoAreaAsistente.'.mascota_png');
    $nombreAsistente = config('panel_alumno.areas.'.$codigoAreaAsistente.'.nombre_asistente', 'Asistente CNI');
    $rutaMascotaAsistente = $mascotaAsistente && file_exists(public_path($mascotaAsistente))
        ? $mascotaAsistente
        : 'images/escudo-cni.png';
    $mascotaAsistenteUrl = asset($rutaMascotaAsistente).'?v='.filemtime(public_path($rutaMascotaAsistente));
    $accionesUrl = $usuarioAsistente?->rol === 'admin' ? [
        'confirmar' => route('admin.asistente.accion.confirmar', ['accion' => '00000000-0000-0000-0000-000000000000']),
        'cancelar' => route('admin.asistente.accion.cancelar', ['accion' => '00000000-0000-0000-0000-000000000000']),
    ] : null;
    $sugerenciasAsistente = match ($usuarioAsistente?->rol) {
        'admin' => [
            'Dame un resumen general de la plataforma',
            'Quiero registrar alumnos',
            '¿Qué alumnos están en riesgo?',
            '¿Cómo importo alumnos desde Excel?',
        ],
        'estudiante' => [
            '¿Cómo me fue en mi último examen?',
            '¿Qué preguntas fallé en mi último examen?',
            '¿En qué cursos estoy más débil?',
            'Ármame un plan de estudio para esta semana',
        ],
        default => [],
    };
@endphp
<div class="cni-asistente" data-asistente data-habilitado="{{ config('asistente.enabled') ? '1' : '0' }}">
<style>
.cni-asistente{--cni-blue:#2563eb;--cni-cyan:#0891b2;--cni-ink:#17233f;--cni-muted:#71809a;position:fixed;right:26px;bottom:24px;z-index:10000;font-family:inherit;color:var(--cni-ink)}
.cni-asistente *{box-sizing:border-box}
.cni-asistente__abrir{display:flex;align-items:center;gap:11px;border:1px solid #dce7f8;border-radius:999px;padding:7px 18px 7px 7px;background:#fff;color:#17233f;font:inherit;font-weight:750;cursor:pointer;box-shadow:0 10px 32px #24436b25;transition:transform .2s,box-shadow .2s}
.cni-asistente__abrir:hover{transform:translateY(-3px);box-shadow:0 15px 35px #24436b35}
.cni-asistente__abrir:focus-visible,.cni-asistente button:focus-visible,.cni-asistente input:focus-visible{outline:3px solid #93c5fd;outline-offset:3px}
.cni-asistente__lanzador-avatar,.cni-asistente__avatar,.cni-asistente__mini-avatar{position:relative;display:grid;place-items:center;overflow:hidden;border-radius:50%;background:linear-gradient(135deg,#dbeafe,#cffafe);border:2px solid #fff;box-shadow:0 0 0 2px #b9d5ff}
.cni-asistente__lanzador-avatar{width:45px;height:45px;flex:none}
.cni-asistente__lanzador-avatar img,.cni-asistente__avatar img,.cni-asistente__mini-avatar img{width:100%;height:100%;object-fit:contain}
.cni-asistente__lanzador-copy{display:flex;flex-direction:column;align-items:flex-start;gap:2px}
.cni-asistente__lanzador-copy small{font-size:10px;font-weight:500;color:#71809a}
.cni-asistente__ventana{display:none;position:absolute;right:0;bottom:76px;width:min(420px,calc(100vw - 28px));height:min(660px,calc(100dvh - 110px));min-height:440px;background:#fff;border:1px solid #e3eaf5;border-radius:28px;box-shadow:0 28px 90px #18365b30;overflow:hidden;flex-direction:column}
.cni-asistente.is-abierto .cni-asistente__ventana{display:flex;animation:cni-chat-in .22s ease-out}
@keyframes cni-chat-in{from{opacity:0;transform:translateY(12px) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
.cni-asistente__cabecera{position:relative;display:flex;align-items:center;gap:13px;padding:17px 17px 16px;background:linear-gradient(115deg,#fff 0%,#f4f8ff 58%,#effbff 100%);border-bottom:1px solid #e8eef7}
.cni-asistente__avatar{width:49px;height:49px;flex:none;padding:2px}
.cni-asistente__identidad{min-width:0;flex:1;display:flex;flex-direction:column;gap:4px}
.cni-asistente__nombre{display:flex;align-items:center;gap:8px;font-size:16px;font-weight:800;letter-spacing:-.3px;color:#172b4d}
.cni-asistente__insignia{padding:3px 8px;border-radius:999px;background:#e8f1ff;color:#2563eb;font-size:9px;font-weight:800;letter-spacing:1px}
.cni-asistente__estado{display:flex;align-items:center;gap:7px;font-size:11px;color:#71809a}
.cni-asistente__estado:before{content:"";width:7px;height:7px;border-radius:50%;background:#94a3b8;box-shadow:0 0 0 3px #e2e8f0}.cni-asistente__estado.is-enabled:before{background:#22c55e;box-shadow:0 0 0 3px #dcfce7}
.cni-asistente__cerrar{width:36px;height:36px;padding:0;display:grid;place-items:center;border:1px solid #e1e8f2;border-radius:12px;background:#fff;color:#64748b;font-size:21px;line-height:0;cursor:pointer;transition:background .2s}
.cni-asistente__cerrar:hover{background:#f1f5f9}
.cni-asistente__mensajes{padding:18px 17px;overflow:auto;flex:1;display:flex;flex-direction:column;gap:14px;background:radial-gradient(ellipse at 8% 0%,#edf5ff 0,transparent 44%),radial-gradient(ellipse at 100% 100%,#effbff 0,transparent 40%),#fbfdff}
.cni-asistente__bienvenida{display:flex;flex-direction:column;align-items:center;text-align:center;padding:17px 5px 9px;gap:9px}
.cni-asistente__bienvenida-avatar{width:86px;height:86px;padding:4px;margin-bottom:7px;border-radius:28px;background:linear-gradient(135deg,#dbeafe,#cffafe);box-shadow:0 12px 28px #3b82f625}
.cni-asistente__bienvenida-avatar img{width:100%;height:100%;object-fit:contain}
.cni-asistente__eyebrow{font-size:10px;font-weight:800;letter-spacing:2px;color:#3b82f6}
.cni-asistente__bienvenida h3{margin:0;color:#172b4d;font-size:26px;line-height:1.15;font-weight:850;letter-spacing:-.8px}
.cni-asistente__bienvenida p{margin:0 0 9px;color:#71809a;font-size:13px;line-height:1.55;max-width:290px}
.cni-asistente__bienvenida{position:relative;isolation:isolate;min-height:100%;width:100%;justify-content:center;align-self:center;padding:22px 16px 20px;gap:11px}
.cni-asistente__bienvenida:before{content:"";position:absolute;z-index:-1;top:13%;left:50%;width:min(260px,78vw);height:min(260px,78vw);transform:translateX(-50%);border-radius:50%;background:radial-gradient(circle,rgba(96,165,250,.20),rgba(34,211,238,.09) 48%,transparent 72%);filter:blur(8px);pointer-events:none}
.cni-asistente__bienvenida-avatar{position:relative;width:92px;height:92px;padding:6px;margin:0 auto 5px;border-radius:29px;background:linear-gradient(145deg,#2563eb,#06b6d4 55%,#8b5cf6);box-shadow:0 18px 42px rgba(37,99,235,.22),0 0 0 9px rgba(219,234,254,.65);animation:cni-mascota-float 4s ease-in-out infinite}
.cni-asistente__bienvenida-avatar:after{content:"";position:absolute;inset:4px;border:1px solid rgba(255,255,255,.75);border-radius:24px;pointer-events:none}
.cni-asistente__bienvenida-avatar img{position:relative;z-index:1;border-radius:23px;background:linear-gradient(145deg,#fff,#eff7ff)}
.cni-asistente__eyebrow{padding:6px 12px;border:1px solid #dbeafe;border-radius:999px;background:rgba(239,246,255,.9);font-size:9px;letter-spacing:2.1px}
.cni-asistente__bienvenida h3{font-size:clamp(27px,7vw,34px);line-height:1.12;letter-spacing:-1.1px;background:linear-gradient(100deg,#102d63 10%,#2563eb 58%,#0891b2);-webkit-background-clip:text;background-clip:text;color:transparent}
.cni-asistente__bienvenida p{width:min(100%,300px);max-width:300px;margin:0 auto;color:#64748b;font-size:13px;line-height:1.65}
@keyframes cni-mascota-float{0%,100%{transform:translateY(0)}50%{transform:translateY(-7px)}}
.cni-asistente__mensajes{background:radial-gradient(ellipse at 50% 0%,rgba(219,234,254,.75),transparent 48%),radial-gradient(ellipse at 100% 100%,rgba(207,250,254,.42),transparent 42%),#f8fbff}
.cni-asistente__cabecera{background:linear-gradient(115deg,#fff 0%,#f4f8ff 58%,#effbff 100%)}
.cni-asistente__avatar{padding:2px;border:2px solid #fff;box-shadow:0 0 0 2px #b8d5ff,0 5px 16px rgba(37,99,235,.15)}
.cni-asistente__pie{background:rgba(255,255,255,.96);backdrop-filter:blur(14px)}
.cni-asistente__form{border-radius:19px;background:#f7faff}
.cni-asistente__enviar{width:46px;height:46px;border-radius:15px;background:linear-gradient(135deg,#1d4ed8,#0891b2);box-shadow:0 9px 20px rgba(37,99,235,.28)}
.cni-asistente__nota{letter-spacing:.15px}
.cni-asistente__abrir{border-color:#d8e5f8;background:rgba(255,255,255,.96);box-shadow:0 12px 34px rgba(20,55,105,.16)}
.cni-asistente__lanzador-avatar{box-shadow:0 0 0 2px #b9d5ff,0 5px 14px rgba(37,99,235,.18)}
.cni-asistente__fila{display:flex;align-items:flex-end;gap:9px;max-width:96%}
.cni-asistente__fila--usuario{align-self:flex-end;justify-content:flex-end;max-width:86%}
.cni-asistente__mini-avatar{width:31px;height:31px;flex:none;padding:1px;border-radius:11px;background:#fff}
.cni-asistente__mensaje{max-width:calc(100% - 40px);padding:11px 14px;border:1px solid #e5eaf3;border-radius:6px 17px 17px 17px;background:#fff;color:#263653;box-shadow:0 4px 14px #1d35570a;white-space:pre-wrap;overflow-wrap:break-word;font-size:13px;line-height:1.58}
.cni-asistente__fila--usuario .cni-asistente__mensaje{max-width:100%;border-color:#cfe0ff;border-radius:17px 6px 17px 17px;background:linear-gradient(135deg,#eaf2ff,#f0f6ff);color:#1d4789}
.cni-asistente__mensaje--error{border-color:#f5d2d2;background:#fff7f7;color:#9b2525}
.cni-asistente__accion{border:1px solid #cfe0ff;border-radius:14px;background:#f5f9ff;padding:12px;color:#263653}
.cni-asistente__accion h4{margin:0 0 9px;font-size:14px}
.cni-asistente__accion-tabla{overflow-x:auto;margin:0 0 12px}
.cni-asistente__accion table{width:100%;border-collapse:collapse;font-size:11.5px}
.cni-asistente__accion th,.cni-asistente__accion td{padding:5px 6px;border-bottom:1px solid #dbe6f7;text-align:left;white-space:nowrap}
.cni-asistente__accion th{font-weight:700;color:#334155;background:#eaf2ff}
.cni-asistente__accion-botones{display:flex;gap:8px}
.cni-asistente__accion button{border:1px solid #cbd5e1;border-radius:9px;padding:8px 12px;background:#fff;color:#334155;font:inherit;cursor:pointer}
.cni-asistente__accion .cni-asistente__accion-confirmar{border-color:var(--cni-blue);background:var(--cni-blue);color:#fff}
.cni-asistente__accion button:disabled{opacity:.55;cursor:wait}
.cni-asistente__accion-resultado{margin:10px 0 0;font-size:12px;line-height:1.5;overflow-wrap:anywhere}
.cni-asistente__accion-resultado--error{color:#9b2525}
.cni-asistente__consultando{display:flex;align-items:center;gap:9px;color:#71809a;font-size:12px}
.cni-asistente__puntos{display:flex;gap:4px;padding:13px 15px;border:1px solid #e5eaf3;border-radius:6px 17px 17px 17px;background:#fff}
.cni-asistente__puntos i{width:6px;height:6px;border-radius:50%;background:#5790e8;animation:cni-dot 1s infinite ease-in-out}
.cni-asistente__puntos i:nth-child(2){animation-delay:.15s}.cni-asistente__puntos i:nth-child(3){animation-delay:.3s}
@keyframes cni-dot{0%,60%,100%{transform:translateY(0);opacity:.45}30%{transform:translateY(-4px);opacity:1}}
.cni-asistente__pie{padding:12px 14px 13px;background:#fff;border-top:1px solid #edf0f6}
.cni-asistente__form{display:flex;align-items:center;gap:9px;padding:5px 5px 5px 16px;border:1px solid #dce5f2;border-radius:18px;background:#f8faff;transition:border-color .2s,box-shadow .2s}
.cni-asistente__form:focus-within{border-color:#8bb4f4;box-shadow:0 0 0 4px #3b82f614}
.cni-asistente__entrada{width:100%;min-width:0;flex:1;border:0!important;outline:0!important;background:transparent!important;color:#1e293b;font:inherit;font-size:13px;padding:10px 0!important;box-shadow:none!important}
.cni-asistente__entrada::placeholder{color:#9aa8bd}
.cni-asistente__enviar{width:43px;height:43px;flex:none;display:grid;place-items:center;border:0;border-radius:14px;background:linear-gradient(135deg,#2563eb,#0891b2);color:#fff;cursor:pointer;font-size:19px;box-shadow:0 7px 15px #2563eb30;transition:transform .15s,opacity .15s}
.cni-asistente__enviar:hover{transform:translateY(-1px)}.cni-asistente__enviar:disabled{opacity:.55;cursor:wait}
.cni-asistente__nota{margin:8px 3px 0;text-align:center;color:#9aa5b7;font-size:10px}
@media(max-width:480px){.cni-asistente{right:13px;bottom:13px}.cni-asistente__ventana{right:-3px;bottom:66px;width:min(420px,calc(100vw - 20px));height:min(680px,calc(100dvh - 92px));min-height:360px}.cni-asistente__abrir{padding-right:14px}.cni-asistente__bienvenida{min-height:100%;padding:14px 12px 16px;gap:9px}.cni-asistente__bienvenida-avatar{width:76px;height:76px;padding:5px;margin-bottom:2px;border-radius:25px}.cni-asistente__bienvenida-avatar:after{border-radius:20px}.cni-asistente__bienvenida-avatar img{border-radius:19px}.cni-asistente__bienvenida h3{font-size:clamp(21px,6vw,25px)}.cni-asistente__bienvenida p{font-size:12px;line-height:1.55}}
@media(max-height:620px){.cni-asistente__bienvenida{min-height:auto;padding:12px 10px;gap:8px}.cni-asistente__bienvenida-avatar{width:68px;height:68px;padding:4px;margin-bottom:0;border-radius:22px}.cni-asistente__bienvenida-avatar:after{border-radius:18px}.cni-asistente__bienvenida-avatar img{border-radius:17px}.cni-asistente__bienvenida h3{font-size:22px}.cni-asistente__bienvenida p{font-size:12px;line-height:1.45}}
@media(prefers-reduced-motion:reduce){.cni-asistente *{animation:none!important;transition:none!important}}
/* Voz: dictado (micrófono) y lectura en voz alta. */
.cni-asistente__microfono{width:43px;height:43px;flex:none;display:grid;place-items:center;border:1px solid #dce5f2;border-radius:14px;background:#fff;color:#1d4ed8;cursor:pointer;font-size:18px;transition:background .2s,border-color .2s}
.cni-asistente__microfono:hover{background:#eef4ff}
.cni-asistente__microfono[hidden]{display:none}
.cni-asistente__microfono:disabled{opacity:.55;cursor:wait}
.cni-asistente__microfono.is-escuchando{background:linear-gradient(135deg,#2563eb,#0891b2);border-color:transparent;color:#fff}
.cni-asistente__microfono.is-escuchando:after{content:"";position:absolute;inset:-4px;border:2px solid rgba(8,145,178,.55);border-radius:50%;animation:cni-mic-anillo 1.4s ease-out infinite;pointer-events:none}
@keyframes cni-mic-anillo{0%{transform:scale(.88);opacity:.85}100%{transform:scale(1.35);opacity:0}}
.cni-asistente__leer{grid-column:2;grid-row:2;justify-self:start;display:inline-flex;align-items:center;gap:6px;min-height:26px;padding:4px 9px;border:1px solid #e5eaf3;border-radius:999px;background:#fff;color:#48607f;cursor:pointer;font:inherit;font-size:10px;font-weight:650;line-height:1}
.cni-asistente__leer svg{width:14px;height:14px;flex:none}
.cni-asistente__leer-ecualizador{display:none;align-items:center;gap:2px;height:12px}
.cni-asistente__leer-ecualizador i{width:2px;height:5px;border-radius:2px;background:currentColor;animation:cni-ecualizador .7s ease-in-out infinite alternate}
.cni-asistente__leer-ecualizador i:nth-child(2){height:9px;animation-delay:.2s}
.cni-asistente__leer-ecualizador i:nth-child(3){height:6px;animation-delay:.4s}
@keyframes cni-ecualizador{to{transform:scaleY(.4);opacity:.55}}
.cni-asistente__leer:hover,.cni-asistente__leer.is-leyendo{background:#e8f1ff;border-color:#cfe0ff}
@media (prefers-reduced-motion:reduce){.cni-asistente__microfono.is-escuchando{animation:none}}
.cni-asistente__cabecera{background:linear-gradient(115deg,#0f2a5f 0%,#1d4ed8 58%,#0891b2 100%);border-bottom:0;color:#fff}
.cni-asistente__nombre{color:#fff}
.cni-asistente__estado{color:rgba(255,255,255,.86)}
.cni-asistente__estado:before{background:#4ade80;box-shadow:0 0 0 3px rgba(74,222,128,.2),0 0 12px rgba(74,222,128,.85)}
.cni-asistente__insignia{background:rgba(255,255,255,.18);color:#fff}
.cni-asistente__cerrar{border-color:rgba(255,255,255,.3);background:rgba(255,255,255,.14);color:#fff}
.cni-asistente__cerrar:hover{background:rgba(255,255,255,.24)}
.cni-asistente__fila:not(.cni-asistente__fila--usuario){display:grid;grid-template-columns:31px minmax(0,1fr);align-items:start;gap:6px 9px}
.cni-asistente__fila:not(.cni-asistente__fila--usuario) .cni-asistente__mini-avatar{grid-column:1;grid-row:1}
.cni-asistente__fila:not(.cni-asistente__fila--usuario) .cni-asistente__mensaje{grid-column:2;grid-row:1;max-width:100%;border-color:#e8edf5;background:#fff;color:#263653;box-shadow:0 5px 16px rgba(25,49,82,.07)}
.cni-asistente__fila--usuario .cni-asistente__mensaje{border-color:transparent;background:linear-gradient(135deg,#2563eb,#0891b2);color:#fff;box-shadow:0 6px 16px rgba(37,99,235,.2)}
.cni-asistente__form{position:relative;overflow:visible;border-radius:999px}
.cni-asistente__microfono{position:relative;overflow:visible;width:42px;height:42px;padding:0;display:grid;place-items:center;border-radius:50%;font-size:0;line-height:0}
.cni-asistente__microfono.is-escuchando{box-shadow:0 7px 15px rgba(37,99,235,.24)}
.cni-asistente__enviar{width:42px;height:42px;padding:0;display:grid;place-items:center;border-radius:50%;font-size:0;line-height:0}
.cni-asistente__microfono svg,.cni-asistente__enviar svg,.cni-asistente__cerrar svg{display:block;flex:none;margin:0}
.cni-asistente__enviar svg{width:20px;height:20px;transform:translate(-1px,1px)}
.cni-asistente__abrir{position:relative}
.cni-asistente__abrir:after{content:"";position:absolute;top:8px;right:9px;width:9px;height:9px;border:2px solid #fff;border-radius:50%;background:#22c55e;box-shadow:0 0 0 2px rgba(34,197,94,.22);animation:cni-en-linea 1.8s ease-in-out infinite}
@keyframes cni-en-linea{50%{box-shadow:0 0 0 5px rgba(34,197,94,0)}}
.cni-asistente__leer.is-leyendo .cni-asistente__leer-ecualizador{display:inline-flex}
@media(prefers-reduced-motion:reduce){.cni-asistente__microfono.is-escuchando:after,.cni-asistente__leer-ecualizador i,.cni-asistente__abrir:after{animation:none!important}}
.cni-asistente__sugerencias{display:grid;grid-template-columns:1fr 1fr;gap:8px;width:100%;max-width:340px;margin-top:6px}
.cni-asistente__sugerencia{padding:9px 11px;border:1px solid #cfe0ff;border-radius:14px;background:#fff;color:#1d4789;font:inherit;font-size:12px;font-weight:650;line-height:1.35;text-align:left;cursor:pointer;box-shadow:0 3px 10px rgba(37,99,235,.08);transition:background .2s,border-color .2s,transform .15s}
.cni-asistente__sugerencia:hover{background:#eef4ff;border-color:#93c5fd;transform:translateY(-1px)}
@media(max-width:480px){.cni-asistente__sugerencias{grid-template-columns:1fr}}
.cni-asistente__bienvenida{justify-content:center;justify-content:safe center;padding:14px 14px 12px;gap:9px}
.cni-asistente__bienvenida h3{font-size:clamp(22px,6vw,27px)}
.cni-asistente__sugerencias{margin-top:4px}
</style>
<section class="cni-asistente__ventana" role="dialog" aria-label="Asistente de inteligencia artificial" aria-modal="false">
    <header class="cni-asistente__cabecera">
        <span class="cni-asistente__avatar"><img src="{{ $mascotaAsistenteUrl }}" alt="Mascota de {{ $nombreAsistente }}" width="49" height="49"></span>
        <span class="cni-asistente__identidad">
            <span class="cni-asistente__nombre">{{ $nombreAsistente }} <span class="cni-asistente__insignia">IA</span></span>
            <span class="cni-asistente__estado {{ config('asistente.enabled') ? 'is-enabled' : 'is-disabled' }}">{{ config('asistente.enabled') ? 'Servicio habilitado · listo para ayudarte' : 'Servicio desactivado' }}</span>
        </span>
        <button class="cni-asistente__cerrar" type="button" data-cerrar aria-label="Cerrar chat"><svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15"/></svg></button>
    </header>
    <div class="cni-asistente__mensajes" data-mensajes aria-live="polite" aria-relevant="additions">
        <div class="cni-asistente__bienvenida" data-bienvenida>
            <div class="cni-asistente__bienvenida-avatar"><img src="{{ $mascotaAsistenteUrl }}" alt="" width="78" height="78"></div>
            <span class="cni-asistente__eyebrow">ASISTENTE IA · CNI</span>
            <h3>¡Hola! Soy {{ $nombreAsistente }}</h3>
            @unless (config('asistente.enabled'))<p>El asistente está desactivado en este momento. El chat seguirá visible, pero podrás enviar consultas cuando el servicio vuelva a estar habilitado.</p>@endunless
            @if (config('asistente.enabled') && count($sugerenciasAsistente))
                <div class="cni-asistente__sugerencias" role="group" aria-label="Preguntas sugeridas">
                    @foreach ($sugerenciasAsistente as $sugerencia)
                        <button type="button" class="cni-asistente__sugerencia" data-sugerencia="{{ $sugerencia }}">{{ $sugerencia }}</button>
                    @endforeach
                </div>
            @endif


        </div>
    </div>
    <div class="cni-asistente__pie">
        <form class="cni-asistente__form" data-form>
            <input class="cni-asistente__entrada" name="mensaje" maxlength="{{ $usuarioAsistente?->rol === 'admin' ? 1000 : 500 }}" required placeholder="Escribe tu pregunta…" autocomplete="off" aria-label="Escribe tu pregunta" @disabled(!config('asistente.enabled'))>
            <button class="cni-asistente__microfono" type="button" data-microfono hidden aria-pressed="false" aria-label="Dictar por voz" title="Dictar por voz" @disabled(!config('asistente.enabled'))><svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="7" y="2.5" width="6" height="10" rx="3"/><path d="M4.5 9.5a5.5 5.5 0 0 0 11 0M10 15v2.5m-3 0h6"/></svg></button>
            <button class="cni-asistente__enviar" type="submit" aria-label="Enviar mensaje" @disabled(!config('asistente.enabled'))><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 3-7.2 18-3.8-7-7-3.8L21 3Z"/><path d="M10 14 21 3"/></svg></button>
        </form>
        <p class="cni-asistente__nota">Asistente inteligente · Simulador CNI</p>
    </div>
</section>
<button class="cni-asistente__abrir" type="button" data-abrir aria-expanded="false" aria-label="Abrir asistente CNI">
    <span class="cni-asistente__lanzador-avatar"><img src="{{ $mascotaAsistenteUrl }}" alt="" width="45" height="45"></span>
    <span class="cni-asistente__lanzador-copy">{{ $nombreAsistente }}<small>Tu asistente IA · ¿Necesitas ayuda?</small></span>
</button>
<script>
(() => {
    const root = document.currentScript.closest('[data-asistente]');
    if (!root || root.dataset.inicializado) return;
    root.dataset.inicializado = '1';
    const open = root.querySelector('[data-abrir]');
    const close = root.querySelector('[data-cerrar]');
    const messages = root.querySelector('[data-mensajes]');
    const welcome = root.querySelector('[data-bienvenida]');
    const form = root.querySelector('[data-form]');
    const input = form.querySelector('input');
    const send = form.querySelector('.cni-asistente__enviar');
    const mic = form.querySelector('[data-microfono]');
    // APIs de voz del navegador; si no existen, los botones no se muestran.
    const Reconocimiento = window.SpeechRecognition || window.webkitSpeechRecognition || null;
    const sintesis = 'speechSynthesis' in window ? window.speechSynthesis : null;
    let lecturaActual = null;
    let vozElegida = null;
    const seleccionarVoz = () => {
        const voces = sintesis?.getVoices() || [];
        const grupos = [
            voces.filter(voz => (voz.lang || '').toLowerCase() === 'es-pe'),
            voces.filter(voz => ['es-419', 'es-us', 'es-mx'].includes((voz.lang || '').toLowerCase())),
            voces.filter(voz => /^es(?:-|$)/i.test(voz.lang || '')),
        ];
        vozElegida = null;
        for (const grupo of grupos) {
            if (grupo.length) {
                vozElegida = grupo.sort((a, b) => {
                    const preferida = voz => /google|microsoft/i.test(voz.name || '') ? 1 : 0;
                    return preferida(b) - preferida(a);
                })[0];
                break;
            }
        }
    };
    if (sintesis) {
        seleccionarVoz();
        sintesis.addEventListener('voiceschanged', seleccionarVoz);
    }
    const actualizarBotonLectura = (boton, activo) => {
        boton.classList.toggle('is-leyendo', activo);
        boton.setAttribute('aria-pressed', String(activo));
        boton.setAttribute('aria-label', activo ? 'Detener lectura' : 'Escuchar respuesta');
        boton.title = activo ? 'Detener lectura' : 'Escuchar respuesta';
        boton.querySelector('.cni-asistente__leer-texto').textContent = activo ? 'Detener' : 'Escuchar';
    };
    const detenerLectura = () => {
        sintesis?.cancel();
        if (lecturaActual) actualizarBotonLectura(lecturaActual, false);
        lecturaActual = null;
    };
    const dividirEnFrases = texto => {
        const frases = texto.match(/[^.!?\n]+[.!?]?/g) || [];
        const trozos = [];
        frases.forEach(frase => {
            let pendiente = frase.trim();
            while (pendiente.length > 180) {
                let corte = pendiente.lastIndexOf(' ', 180);
                if (corte <= 0) corte = 180;
                trozos.push(pendiente.slice(0, corte).trim());
                pendiente = pendiente.slice(corte).trim();
            }
            if (pendiente) trozos.push(pendiente);
        });
        return trozos;
    };
    const leer = (boton, texto) => {
        // Un segundo clic sobre la misma respuesta detiene la lectura.
        if (lecturaActual === boton) { detenerLectura(); return; }
        detenerLectura();
        const frases = dividirEnFrases(texto);
        if (!frases.length) return;
        lecturaActual = boton;
        actualizarBotonLectura(boton, true);
        let pendientes = frases.length;
        frases.forEach(frase => {
            const voz = new SpeechSynthesisUtterance(frase);
            voz.lang = 'es-PE';
            voz.rate = 1.05;
            if (vozElegida) voz.voice = vozElegida;
            voz.onend = () => {
                if (lecturaActual !== boton) return;
                pendientes -= 1;
                if (pendientes === 0) detenerLectura();
            };
            voz.onerror = () => { if (lecturaActual === boton) detenerLectura(); };
            sintesis.speak(voz);
        });
    };
    const mascotUrl = @json($mascotaAsistenteUrl);
    const accionesUrl = @json($accionesUrl);
    const session = window.crypto?.randomUUID ? crypto.randomUUID() : String(Date.now());
    const headers = () => ({'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token())});
    const scrollBottom = () => { messages.scrollTop = messages.scrollHeight; };
    const add = (value, kind = 'bot') => {
        const row = document.createElement('div');
        row.className = 'cni-asistente__fila' + (kind === 'usuario' ? ' cni-asistente__fila--usuario' : '');
        if (kind !== 'usuario') {
            const avatar = document.createElement('span');
            avatar.className = 'cni-asistente__mini-avatar';
            const img = document.createElement('img');
            img.src = mascotUrl;
            img.alt = '';
            avatar.appendChild(img);
            row.appendChild(avatar);
        }
        const bubble = document.createElement('div');
        bubble.className = 'cni-asistente__mensaje' + (kind === 'error' ? ' cni-asistente__mensaje--error' : '');
        bubble.textContent = value;
        row.appendChild(bubble);
        // Solo las respuestas del asistente se pueden escuchar.
        if (kind === 'bot' && sintesis) {
            const escuchar = document.createElement('button');
            escuchar.type = 'button';
            escuchar.className = 'cni-asistente__leer';
            const svgNamespace = 'http://www.w3.org/2000/svg';
            const icono = document.createElementNS(svgNamespace, 'svg');
            icono.setAttribute('viewBox', '0 0 24 24');
            icono.setAttribute('fill', 'none');
            icono.setAttribute('stroke', 'currentColor');
            icono.setAttribute('stroke-width', '1.8');
            icono.setAttribute('stroke-linecap', 'round');
            icono.setAttribute('stroke-linejoin', 'round');
            icono.setAttribute('aria-hidden', 'true');
            icono.setAttribute('focusable', 'false');
            ['M11 5 6 9H3v6h3l5 4V5Z', 'M15.5 8.5a5 5 0 0 1 0 7', 'M19 5a10 10 0 0 1 0 14'].forEach(d => {
                const path = document.createElementNS(svgNamespace, 'path');
                path.setAttribute('d', d);
                icono.appendChild(path);
            });
            escuchar.appendChild(icono);
            const etiqueta = document.createElement('span');
            etiqueta.className = 'cni-asistente__leer-texto';
            etiqueta.textContent = 'Escuchar';
            escuchar.appendChild(etiqueta);
            const ecualizador = document.createElement('span');
            ecualizador.className = 'cni-asistente__leer-ecualizador';
            ecualizador.setAttribute('aria-hidden', 'true');
            for (let i = 0; i < 3; i += 1) ecualizador.appendChild(document.createElement('i'));
            escuchar.appendChild(ecualizador);
            escuchar.setAttribute('aria-label', 'Escuchar respuesta');
            escuchar.setAttribute('aria-pressed', 'false');
            escuchar.title = 'Escuchar respuesta';
            escuchar.addEventListener('click', () => leer(escuchar, value));
            row.appendChild(escuchar);
        }
        messages.appendChild(row);
        scrollBottom();
        return row;
    };
    // Dictado: rellena el campo para que el usuario revise antes de enviar.
    let dictado = null;
    let dictadoActivo = false;
    let temporizadorDictado = null;
    const limpiarTemporizadorDictado = () => {
        if (temporizadorDictado !== null) {
            clearTimeout(temporizadorDictado);
            temporizadorDictado = null;
        }
    };
    const reiniciarTemporizadorDictado = () => {
        limpiarTemporizadorDictado();
        temporizadorDictado = setTimeout(() => {
            temporizadorDictado = null;
            if (!dictadoActivo) return;
            dictadoActivo = false;
            dictado?.stop();
        }, 60000);
    };
    const marcarDictado = activo => {
        mic.classList.toggle('is-escuchando', activo);
        mic.setAttribute('aria-pressed', activo ? 'true' : 'false');
        mic.setAttribute('aria-label', activo ? 'Detener dictado' : 'Dictar por voz');
        mic.title = activo ? 'Detener dictado' : 'Dictar por voz';
        input.placeholder = activo ? 'Escuchando… habla ahora' : 'Escribe tu pregunta…';
    };
    const detenerDictado = () => {
        dictadoActivo = false;
        limpiarTemporizadorDictado();
        dictado?.stop();
    };
    if (Reconocimiento && mic) {
        mic.hidden = false;
        mic.addEventListener('click', () => {
            if (dictado && !dictadoActivo) return;
            if (dictadoActivo) { detenerDictado(); return; }
            detenerLectura();
            let base = input.value.trim() ? input.value.trimEnd() + ' ' : '';
            dictado = new Reconocimiento();
            const sesion = dictado;
            dictadoActivo = true;
            dictado.lang = 'es-PE';
            dictado.interimResults = true;
            dictado.continuous = true;
            dictado.maxAlternatives = 1;
            dictado.onstart = () => {
                marcarDictado(true);
                if (temporizadorDictado === null) reiniciarTemporizadorDictado();
            };
            dictado.onresult = event => {
                const texto = Array.from(event.results).map(r => r[0].transcript).join('');
                input.value = (base + texto).slice(0, input.maxLength > 0 ? input.maxLength : 500);
                reiniciarTemporizadorDictado();
            };
            dictado.onerror = event => {
                if (event.error === 'not-allowed' || event.error === 'service-not-allowed') {
                    dictadoActivo = false;
                    limpiarTemporizadorDictado();
                    add('Permite el uso del micrófono en tu navegador para dictar tu pregunta.', 'error');
                } else if (event.error === 'audio-capture') {
                    dictadoActivo = false;
                    limpiarTemporizadorDictado();
                    add('No se pudo acceder al micrófono. Revisa el dispositivo e inténtalo de nuevo.', 'error');
                } else if (event.error === 'network') {
                    dictadoActivo = false;
                    limpiarTemporizadorDictado();
                    add('El dictado por voz necesita Google Chrome y conexión a internet. Puedes escribir tu pregunta.', 'error');
                }
            };
            dictado.onend = () => {
                if (dictado !== sesion) return;
                if (dictadoActivo) {
                    base = input.value.trim() ? input.value.trimEnd() + ' ' : '';
                    try { sesion.start(); } catch (_) {
                        dictadoActivo = false;
                        limpiarTemporizadorDictado();
                        dictado = null;
                        marcarDictado(false);
                        input.focus();
                        add('No se pudo reanudar el dictado. Inténtalo de nuevo.', 'error');
                    }
                    return;
                }
                limpiarTemporizadorDictado();
                dictado = null;
                marcarDictado(false);
                input.focus();
            };
            try { sesion.start(); } catch (_) {
                dictadoActivo = false;
                limpiarTemporizadorDictado();
                dictado = null;
                marcarDictado(false);
                add('No se pudo iniciar el dictado. Inténtalo de nuevo.', 'error');
            }
        });
    }
    const addAccion = accion => {
        if (!accionesUrl || accion?.tipo !== 'crear_alumnos' || !Array.isArray(accion.datos)) return;
        const card = document.createElement('div');
        card.className = 'cni-asistente__accion';
        const title = document.createElement('h4');
        title.textContent = accion.datos.length === 1 ? 'Confirmar registro de 1 alumno' : `Confirmar registro de ${accion.datos.length} alumnos`;
        card.appendChild(title);
        // La tabla permite revisar todo el lote antes de confirmarlo de una sola vez.
        const contenedor = document.createElement('div');
        contenedor.className = 'cni-asistente__accion-tabla';
        const tabla = document.createElement('table');
        const encabezado = tabla.createTHead().insertRow();
        ['#', 'DNI', 'Apellidos', 'Nombres', 'Grado', 'Sección'].forEach(texto => {
            const celda = document.createElement('th');
            celda.textContent = texto;
            encabezado.appendChild(celda);
        });
        const cuerpo = tabla.createTBody();
        accion.datos.forEach((alumno, indice) => {
            const fila = cuerpo.insertRow();
            [String(indice + 1), alumno?.dni, alumno?.apellidos, alumno?.nombres, alumno?.grado, alumno?.seccion]
                .forEach(valor => { fila.insertCell().textContent = String(valor ?? ''); });
        });
        contenedor.appendChild(tabla);
        card.appendChild(contenedor);
        const buttons = document.createElement('div');
        buttons.className = 'cni-asistente__accion-botones';
        const confirm = document.createElement('button');
        confirm.type = 'button';
        confirm.className = 'cni-asistente__accion-confirmar';
        confirm.textContent = 'Confirmar';
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.textContent = 'Cancelar';
        buttons.append(confirm, cancel);
        card.appendChild(buttons);
        const ejecutar = async operacion => {
            confirm.disabled = cancel.disabled = true;
            const resultado = document.createElement('p');
            resultado.className = 'cni-asistente__accion-resultado';
            try {
                const url = accionesUrl[operacion].replace('00000000-0000-0000-0000-000000000000', encodeURIComponent(accion.id));
                const response = await fetch(url, {method: 'POST', headers: headers()});
                const data = await response.json();
                resultado.textContent = data.mensaje || 'No se pudo completar la acción.';
                if (!response.ok) resultado.classList.add('cni-asistente__accion-resultado--error');
            } catch (_) {
                resultado.textContent = 'No se pudo completar la acción. Inténtalo de nuevo.';
                resultado.classList.add('cni-asistente__accion-resultado--error');
            }
            buttons.replaceWith(resultado);
            scrollBottom();
        };
        confirm.addEventListener('click', () => ejecutar('confirmar', confirm));
        cancel.addEventListener('click', () => ejecutar('cancelar', cancel));
        messages.appendChild(card);
        scrollBottom();
    };
    const toggle = visible => {
        if (!visible) { detenerDictado(); detenerLectura(); }
        root.classList.toggle('is-abierto', visible);
        open.setAttribute('aria-expanded', String(visible));
        if (visible) input.focus();
        else open.focus();
    };
    const sendMessage = async raw => {
        const mensaje = (raw || '').trim();
        if (!mensaje || mensaje.length > input.maxLength || send.disabled) return;
        if (dictadoActivo) detenerDictado();
        welcome?.remove();
        add(mensaje, 'usuario');
        input.value = '';
        input.disabled = send.disabled = true; if (mic) mic.disabled = true;
        const waiting = document.createElement('div');
        waiting.className = 'cni-asistente__consultando';
        const avatar = document.createElement('span');
        avatar.className = 'cni-asistente__mini-avatar';
        const img = document.createElement('img');
        img.src = mascotUrl;
        img.alt = '';
        avatar.appendChild(img);
        const dots = document.createElement('span');
        dots.className = 'cni-asistente__puntos';
        dots.innerHTML = '<i></i><i></i><i></i>';
        waiting.append(avatar, dots);
        messages.appendChild(waiting);
        scrollBottom();
        try {
            const response = await fetch(@json(route('asistente.chat')), {
                method: 'POST',
                headers: headers(),
                body: JSON.stringify({mensaje, sesion: session})
            });
            const data = await response.json();
            waiting.remove();
            if (!response.ok) throw new Error(data.message || 'No se pudo procesar tu consulta.');
            add(data.respuesta || 'El asistente no está disponible en este momento.');
            if (data.accion) addAccion(data.accion);
        } catch (_) {
            waiting.remove();
            add('No pude conectarme en este momento. Inténtalo nuevamente en un minuto.', 'error');
        } finally {
            input.disabled = send.disabled = false; if (mic) mic.disabled = false;
            input.focus();
        }
    };
    open.addEventListener('click', () => toggle(true));
    close.addEventListener('click', () => toggle(false));
        document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && root.classList.contains('is-abierto')) toggle(false);
    });
    // Preguntas sugeridas: envían el texto como si el usuario lo hubiera escrito.
    root.querySelectorAll('[data-sugerencia]').forEach(boton => {
        boton.addEventListener('click', () => sendMessage(boton.dataset.sugerencia));
    });

    form.addEventListener('submit', event => {
        event.preventDefault();
        sendMessage(input.value);
    });
})();
</script>
</div>
