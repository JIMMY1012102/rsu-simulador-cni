@extends('layouts.app')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
<link rel="stylesheet" href="{{ asset('css/dwh-admin.css') }}?v={{ filemtime(public_path('css/dwh-admin.css')) }}">
@endpush

@section('content')
<div class="cni-workspace dwh-workspace">
    <aside class="cni-sidebar" id="dwh-admin-sidebar" aria-label="Menú del Data Warehouse">
        <button type="button" class="cni-admin-sidebar-close" data-dwh-menu-close aria-label="Cerrar menú lateral">×</button>
        <a class="cni-brand" href="{{ route('dwh.admin') }}">
            <span class="cni-brand__seal"><span aria-hidden="true">▥</span></span>
            <span class="cni-brand__copy"><strong>DATA WAREHOUSE</strong><small>Gobierno y analítica CNI</small></span>
        </a>
        <div class="cni-sidebar__scroll">
            <div class="cni-nav-caption">ADMINISTRACIÓN ANALÍTICA</div>
            <nav class="cni-nav" aria-label="Secciones del Data Warehouse">
                @php
                    $dwhItems = [
                        ['resumen', 'Resumen', '▦'],
                        ['modelo', 'Modelo estrella', '◇'],
                        ['etl', 'Procesos ETL', '⇄'],
                        ['calidad', 'Calidad de datos', '✓'],
                        ['estabilidad', 'Estabilidad', '⌁'],
                        ['auditoria', 'Auditoría y linaje', '⌕'],
                        ['configuracion', 'Configuración', '⚙'],
                    ];
                @endphp
                @foreach($dwhItems as [$key, $label, $icon])
                    <a href="{{ route('dwh.admin', ['seccion' => $key]) }}"
                       @class(['cni-nav__link', 'is-current' => ($seccion ?? 'resumen') === $key])
                       @if(($seccion ?? 'resumen') === $key) aria-current="page" @endif>
                        <span class="cni-nav__icon" aria-hidden="true">{{ $icon }}</span><span>{{ $label }}</span>
                    </a>
                @endforeach
            </nav>
            <div class="cni-nav-caption dwh-nav-caption-secondary">ANÁLISIS AVANZADO</div>
            <nav class="cni-nav" aria-label="Consultas OLAP">
                @foreach(['drill-down','roll-up','slice','dice','pivot'] as $op)
                    <a href="{{ route('dwh.olap', $op) }}" class="cni-nav__link">
                        <span class="cni-nav__icon" aria-hidden="true">↗</span><span>{{ strtoupper($op) }}</span>
                    </a>
                @endforeach
            </nav>
        </div>
        <div class="cni-sidebar__footer">
            <div class="cni-sidebar__notice"><span class="cni-live-dot"></span><strong>Entorno analítico</strong></div>
            <div class="cni-sidebar__meta">Datos consultados desde el esquema dwh_*</div>
        </div>
    </aside>
    <button type="button" class="cni-admin-backdrop" data-dwh-menu-backdrop aria-label="Cerrar menú lateral" hidden></button>
    <div class="cni-stage">
        <header class="cni-topbar">
            <div class="cni-topbar__context">
                <button type="button" class="cni-admin-menu-toggle" data-dwh-menu-toggle aria-controls="dwh-admin-sidebar" aria-expanded="true" aria-label="Ocultar menú lateral"><span aria-hidden="true">☰</span></button>
                <span class="cni-topbar__section">Data Warehouse</span><span class="cni-topbar__separator">/</span>
                <strong>@yield('dwh-page', 'Resumen')</strong>
            </div>
            <div class="cni-topbar__right">
                <div class="cni-account"><span class="cni-account__avatar" aria-hidden="true">A</span><span class="cni-account__text"><strong>Administrador</strong><small>{{ auth('web')->user()->usuario }}</small></span></div>
                <form action="{{ route('logout') }}" method="POST" class="cni-signout-form">@csrf<button type="submit" class="cni-signout">Salir <span aria-hidden="true">↗</span></button></form>
            </div>
        </header>
        <main class="cni-content dwh-content">
            @if(session('status'))<div class="cni-toast" role="status"><span aria-hidden="true">✓</span>{{ session('status') }}</div>@endif
            @if($errors->any())
                <div class="dwh-alert" role="alert"><strong>Revisa la información:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            @yield('dwh-content')
        </main>
    </div>
</div>
<script>
(() => {
    const workspace = document.querySelector('.dwh-workspace');
    if (!workspace) return;
    const sidebar = workspace.querySelector('#dwh-admin-sidebar');
    const toggle = workspace.querySelector('[data-dwh-menu-toggle]');
    const close = workspace.querySelector('[data-dwh-menu-close]');
    const backdrop = workspace.querySelector('[data-dwh-menu-backdrop]');
    const mobile = window.matchMedia('(max-width: 900px)');
    let desktopOpen = true;
    try { desktopOpen = localStorage.getItem('cni.dwh.menu') !== 'closed'; } catch {}
    let open = mobile.matches ? false : desktopOpen;
    const render = () => {
        workspace.classList.toggle('is-admin-menu-closed', !open);
        sidebar.inert = !open;
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Ocultar menú lateral' : 'Mostrar menú lateral');
        backdrop.hidden = !mobile.matches || !open;
    };
    const hide = () => { open = false; render(); toggle.focus(); };
    toggle.addEventListener('click', () => {
        open = !open;
        if (!mobile.matches) {
            desktopOpen = open;
            try { localStorage.setItem('cni.dwh.menu', open ? 'open' : 'closed'); } catch {}
        }
        render();
    });
    close.addEventListener('click', hide);
    backdrop.addEventListener('click', hide);
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && mobile.matches && open) hide(); });
    mobile.addEventListener('change', () => { open = mobile.matches ? false : desktopOpen; render(); });
    render();
})();
</script>
@if (config('asistente.enabled') && auth('web')->check() && auth('web')->user()->rol === 'admin')
    <x-asistente-chat />
@endif
@endsection
