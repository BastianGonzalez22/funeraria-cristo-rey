<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo', 'Panel') · {{ config('funeraria.nombre') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    @stack('head')
</head>
<body>
@php
    $u = auth()->user();
    $rol = $u->nombreRol();
    $nav = function (string $ruta, string $texto, string $ico, $cuenta = null, ?string $patron = null) {
        $activo = request()->routeIs(...explode('|', $patron ?? $ruta)) ? 'activo' : '';
        $badge = $cuenta ? '<span class="cuenta">'.$cuenta.'</span>' : '';
        return '<a href="'.route($ruta).'" class="'.$activo.'"><span class="ico">'.$ico.'</span>'.e($texto).$badge.'</a>';
    };
    $enRevision = $u->puede('solicitudes') ? \App\Models\Solicitud::whereIn('estado', ['en_revision', 'con_observaciones'])->count() : 0;
    $abonosPendientes = $u->puede('finanzas') ? \App\Models\Abono::where('estado', 'pendiente')->count() : 0;
    $stockBajo = $u->puede('reposicion') ? \App\Models\Urna::where('estado', 'reponer')->count() : 0;
@endphp
<div class="app">
    <aside class="sidebar">
        <div class="brand">
            <div class="nombre">{{ config('funeraria.nombre') }}</div>
            <div class="sub">{{ $u->puede('portal') ? 'Portal de familias' : 'Sistema de gestión integral' }}</div>
        </div>
        <nav>
            @if ($u->puede('portal'))
                <div class="seccion">Mis trámites</div>
                {!! $nav('portal.create', 'Nueva solicitud', '+') !!}
                {!! $nav('portal.index', 'Mis solicitudes', '▤', null, 'portal.index|portal.show|portal.edit') !!}
                {!! $nav('portal.pagos', 'Mis pagos', '●') !!}
            @endif

            @if ($u->puede('dashboard', 'solicitudes', 'clientes', 'stock', 'urnas', 'salas', 'boletas', 'reposicion', 'flota', 'calendario', 'finanzas', 'itinerarios'))
                <div class="seccion">Principal</div>
                @if ($u->puede('dashboard')) {!! $nav('dashboard', 'Dashboard', '■') !!} @endif
                @if ($u->puede('solicitudes')) {!! $nav('solicitudes.index', 'Solicitudes', '▤', $enRevision, 'solicitudes.*') !!} @endif
                @if ($u->puede('clientes')) {!! $nav('clientes.create', 'Registro de clientes', '✎', null, 'clientes.*') !!} @endif
                @if ($u->puede('stock', 'urnas', 'reposicion')) {!! $nav('urnas.index', $u->puede('urnas') ? 'Stock de Urnas' : 'Bodega de urnas', '◆', null, 'urnas.*|unidades.*') !!} @endif
                @if ($u->puede('reposicion')) {!! $nav('reposicion.index', 'Reposición', '⇪', $stockBajo ?: null) !!} @endif
                @if ($u->puede('flota')) {!! $nav('flota.index', 'Flota y Cortejos', '▶', null, 'flota.*') !!} @endif
                @if ($u->puede('salas')) {!! $nav('salas.index', 'Salas de velatorio', '▢') !!} @endif
                @if ($u->puede('itinerarios')) {!! $nav('itinerario.index', $u->puede('flota') ? 'Rutas de choferes' : 'Mis rutas', '➜', null, 'itinerario.*') !!} @endif
                @if ($u->puede('calendario')) {!! $nav('calendario.index', 'Calendario', '▦') !!} @endif
                @if ($u->puede('finanzas')) {!! $nav('abonos.index', 'Abonos y Pagos', '●', $abonosPendientes ?: null, 'abonos.*|contratos.*') !!} @endif
                @if ($u->puede('boletas')) {!! $nav('boletas.index', 'Boletas (SII)', '▤') !!} @endif
            @endif

            @if ($u->puede('usuarios', 'roles', 'convenios', 'personal', 'web', 'reportes', 'auditoria', 'configuracion'))
                <div class="seccion">Administración</div>
                @if ($u->puede('usuarios', 'roles')) {!! $nav('usuarios.index', 'Usuarios y Roles', '◉', null, 'usuarios.*|roles.*') !!} @endif
                @if ($u->puede('convenios')) {!! $nav('convenios.index', 'Convenios', '▭', null, 'convenios.*') !!} @endif
                @if ($u->puede('personal')) {!! $nav('personal.index', 'Personal y vehículos', '☰', null, 'personal.*') !!} @endif
                @if ($u->puede('web')) {!! $nav('web.index', 'Sitio web y opiniones', '✉', null, 'web.*') !!} @endif
                @if ($u->puede('reportes')) {!! $nav('reportes.index', 'Reportes', '▨') !!} @endif
                @if ($u->puede('auditoria')) {!! $nav('auditoria.index', 'Auditoría', '⚑') !!} @endif
                @if ($u->puede('configuracion')) {!! $nav('configuracion.index', 'Configuración', '⚙') !!} @endif
            @endif

            <div class="seccion">Funeraria</div>
            <a href="{{ route('inicio') }}" target="_blank"><span class="ico">⌂</span>Ver sitio público</a>
            @if ($u->puede('portal'))
                <a href="{{ whatsapp_url(null, 'Hola, necesito información') }}" target="_blank" rel="noopener"><span class="ico">✆</span>WhatsApp</a>
            @endif
        </nav>
        <div class="usuario">
            <div class="avatar">{{ $u->iniciales() }}</div>
            <div class="grow">
                <div class="n">{{ $u->nombre }}</div>
                <div class="r">{{ ucfirst($rol) }}</div>
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Cerrar sesión</button></form>
            </div>
        </div>
    </aside>

    <div class="main">
        <header class="topbar">
            <div class="flex">
                <button class="menu-movil" type="button" data-toggle-menu aria-label="Menú">☰</button>
                <div class="titulo">
                    <h1>@yield('titulo')</h1>
                    @hasSection('subtitulo')<p>@yield('subtitulo')</p>@endif
                </div>
            </div>
            @php
                $campana = app(\App\Services\AlertaService::class)->campana($u);
                $nCampana = count($campana);
            @endphp
            <div class="topbar-der">
                <div class="acciones flex flex-wrap">@yield('acciones')</div>
                <details class="campana" data-campana>
                    <summary title="Notificaciones" aria-label="Notificaciones: {{ $nCampana }}">
                        <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M12 22a2.5 2.5 0 0 0 2.45-2h-4.9A2.5 2.5 0 0 0 12 22Zm7-6V11a7 7 0 0 0-5.5-6.84V3.5a1.5 1.5 0 0 0-3 0v.66A7 7 0 0 0 5 11v5l-1.7 1.7A1 1 0 0 0 4 19.4h16a1 1 0 0 0 .7-1.7L19 16Z"/></svg>
                        @if ($nCampana)<span class="campana-num">{{ $nCampana > 9 ? '9+' : $nCampana }}</span>@endif
                    </summary>
                    <div class="campana-panel">
                        <div class="campana-head">Notificaciones @if ($nCampana)<span class="muted">· {{ $nCampana }}</span>@endif</div>
                        @forelse ($campana as $n)
                            <a href="{{ $n['url'] }}" class="campana-item nivel-{{ $n['nivel'] }}">
                                <span class="campana-ico">{{ $n['icono'] }}</span>
                                <span><span class="campana-txt">{{ $n['texto'] }}</span>@if ($n['detalle'])<span class="campana-det">{{ $n['detalle'] }}</span>@endif</span>
                            </a>
                        @empty
                            <div class="campana-vacio">Todo al día: no hay pendientes.</div>
                        @endforelse
                    </div>
                </details>
            </div>
        </header>
        <main class="contenido">
            @include('partials.avisos')
            @yield('contenido')
        </main>
    </div>
</div>
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
@stack('scripts')
</body>
</html>
