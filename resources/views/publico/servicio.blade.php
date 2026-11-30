@extends('layouts.publico')
@section('titulo', 'Servicio de '.$s->nombre_fallecido)
@php
    $urlPagina = route('publico.servicio', $s->token_publico);
    $urlTarjeta = route('publico.tarjeta', $s->token_publico);
    $textoCompartir = 'En memoria de '.$s->nombre_fallecido.'. Información del velatorio y libro de condolencias:';
@endphp
@push('meta')
    <meta property="og:type" content="website">
    <meta property="og:title" content="En memoria de {{ $s->nombre_fallecido }}">
    <meta property="og:description" content="{{ $s->frase_recuerdo ?: 'Información del velatorio, misa y cortejo, y libro de condolencias.' }}">
    <meta property="og:url" content="{{ $urlPagina }}">
    <meta property="og:image" content="{{ $urlTarjeta }}">
    <meta property="og:image:width" content="1080">
    <meta property="og:image:height" content="1350">
    <meta name="twitter:card" content="summary_large_image">
@endpush
@section('contenido')
<section class="hero" style="padding:48px 24px">
    <div class="wrap">
        <p class="small" style="letter-spacing:.15em;text-transform:uppercase;color:#b59a77">En memoria de</p>
        <h1>{{ $s->nombre_fallecido }}</h1>
        @if ($s->anosDeVida())<p style="font-family:var(--serif);font-size:20px;margin:-6px 0 6px">{{ $s->anosDeVida() }}</p>@endif
        @if ($s->frase_recuerdo)<p style="font-style:italic">«{{ $s->frase_recuerdo }}»</p>@endif
        <p>{{ $s->cliente->nombre_familia }} agradece su compañía en este momento.</p>
    </div>
</section>
<section class="seccion-pub">
    <div class="grid-2">
        <div>
            <div class="card">
                <div class="card-header"><h2>Información del servicio</h2></div>
                <div class="card-body p0">
                    <table class="tabla">
                        @if ($s->lugar_velatorio)
                            <tr><td class="strong">Velatorio</td><td>{{ $s->lugar_velatorio }}<br><a href="{{ mapa_url($s->lugar_velatorio) }}" target="_blank" class="small">Cómo llegar</a></td></tr>
                        @endif
                        @if ($s->misa_lugar || $s->misa_hora)
                            <tr><td class="strong">Misa / ceremonia</td><td>{{ $s->misa_hora ? ucfirst(fecha($s->misa_hora, 'l d \d\e F, H:i')) : '' }}<br>{{ $s->misa_lugar }}
                                @if ($s->misa_lugar)<br><a href="{{ mapa_url($s->misa_lugar) }}" target="_blank" class="small">Cómo llegar</a>@endif</td></tr>
                        @endif
                        <tr><td class="strong">Cortejo</td><td>{{ ucfirst(fecha($s->fecha_hora, 'l d \d\e F, H:i')) }}</td></tr>
                        @foreach ($s->asignacion?->hoja_ruta ?? [] as $p)
                            <tr><td>{{ $p['hora'] ?? '' }}</td><td>{{ $p['lugar'] ?? '' }} — {{ $p['direccion'] ?? '' }}</td></tr>
                        @endforeach
                        @if ($s->cementerio_crematorio)
                            <tr><td class="strong">{{ $s->destino_final === 'cremacion' ? 'Crematorio' : 'Cementerio' }}</td><td>{{ $s->cementerio_crematorio }} {{ $s->sepultura_hora ? '· '.$s->sepultura_hora->format('H:i') : '' }}<br><a href="{{ mapa_url($s->cementerio_crematorio) }}" target="_blank" class="small">Cómo llegar</a></td></tr>
                        @endif
                    </table>
                </div>
                <div class="card-body"><a class="btn btn-whatsapp btn-sm" target="_blank" href="{{ whatsapp_url('', 'Información del servicio de '.$s->nombre_fallecido.': '.url()->current()) }}">Compartir por WhatsApp</a></div>
            </div>
            <div class="card" id="tarjeta">
                <div class="card-header"><h2>Tarjeta recordatorio</h2><span class="meta">Compártala en sus redes</span></div>
                <div class="card-body tarjeta-grid">
                    <a href="{{ $urlTarjeta }}" target="_blank" class="tarjeta-preview"><img src="{{ $urlTarjeta }}?v={{ $s->updated_at?->timestamp }}" alt="Tarjeta recordatorio de {{ $s->nombre_fallecido }}" loading="lazy"></a>
                    <div class="flex flex-wrap" style="align-content:flex-start">
                        <a href="{{ $urlTarjeta }}?descargar=1" class="btn btn-primary btn-sm">Descargar imagen</a>
                        <a href="https://wa.me/?text={{ rawurlencode($textoCompartir.' '.$urlPagina) }}" target="_blank" rel="noopener" class="btn btn-whatsapp btn-sm">WhatsApp</a>
                        <a href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($urlPagina) }}" target="_blank" rel="noopener" class="btn btn-facebook btn-sm">Facebook</a>
                        <a href="https://twitter.com/intent/tweet?text={{ rawurlencode($textoCompartir) }}&url={{ rawurlencode($urlPagina) }}" target="_blank" rel="noopener" class="btn btn-x btn-sm">X</a>
                        <p class="xs muted mt-1 mb-0">Para Instagram, descargue la imagen y súbala como publicación o historia.</p>
                    </div>
                </div>
            </div>
        </div>
        <div>
            <div class="card">
                <div class="card-header"><h2>Libro de condolencias</h2><span class="meta">{{ $s->condolencias->count() }} mensajes</span></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('publico.condolencia', $s->token_publico) }}" class="mb-3">
                        @csrf
                        <input type="text" name="sitio_web" class="hidden" tabindex="-1" autocomplete="off">
                        <div class="campo mb-1"><label>Su nombre</label><input class="input" name="nombre" required maxlength="120"></div>
                        <div class="campo mb-1"><label>Mensaje</label><textarea class="input" name="mensaje" required maxlength="1000"></textarea></div>
                        <button class="btn btn-primary btn-sm">Firmar el libro</button>
                    </form>
                    @foreach ($s->condolencias as $c)
                        <div class="condolencia"><strong>{{ $c->nombre }}</strong> <span class="xs muted">{{ fecha($c->created_at, 'd M, H:i') }}</span><p class="small mb-0 mt-0">{{ $c->mensaje }}</p></div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
