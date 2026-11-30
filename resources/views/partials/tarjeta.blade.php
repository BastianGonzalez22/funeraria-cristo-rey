{{-- Tarjeta recordatorio: vista previa, datos y botones para compartir. Parámetros: $s, $accion, $imagen --}}
@php
    $publicada = $s->publicar_servicio && in_array($s->estado, ['aprobada', 'finalizada']);
    $urlPagina = route('publico.servicio', $s->token_publico);
    $urlImagen = route('publico.tarjeta', $s->token_publico);
    $textoCompartir = 'En memoria de '.$s->nombre_fallecido.'. Información del velatorio y libro de condolencias:';
@endphp
<div class="card" id="tarjeta">
    <div class="card-header"><h2>Tarjeta recordatorio</h2><span class="meta">Para compartir en redes sociales</span></div>
    <div class="card-body tarjeta-grid">
        <a href="{{ $imagen }}" target="_blank" class="tarjeta-preview"><img src="{{ $imagen }}?v={{ $s->updated_at?->timestamp }}" alt="Tarjeta recordatorio de {{ $s->nombre_fallecido }}" loading="lazy"></a>
        <div>
            <form method="POST" action="{{ $accion }}" enctype="multipart/form-data">
                @csrf
                <div class="campo mb-2"><label>Foto del ser querido</label><input class="input" type="file" name="foto" accept="image/jpeg,image/png,image/webp">
                    <div class="ayuda">JPG, PNG o WEBP, máx. 4 MB. Se recorta en círculo.</div>
                    @if ($s->foto_difunto_path)<label class="check small mt-1"><input type="checkbox" name="quitar_foto" value="1"> Quitar la foto actual</label>@endif</div>
                <div class="campo mb-2"><label>Fecha de nacimiento</label><input class="input" type="date" name="fecha_nacimiento" value="{{ old('fecha_nacimiento', $s->fecha_nacimiento?->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}"></div>
                <div class="campo mb-2"><label>Frase de recuerdo</label><input class="input" name="frase_recuerdo" maxlength="200" value="{{ old('frase_recuerdo', $s->frase_recuerdo) }}" placeholder="Ej: Siempre vivirás en nuestros corazones"></div>
                <button class="btn btn-primary btn-sm">Guardar tarjeta</button>
            </form>
            <hr>
            @if ($publicada)
                <p class="small muted mt-0 mb-1">Compartir:</p>
                <div class="flex flex-wrap">
                    <a href="{{ $urlImagen }}?descargar=1" class="btn btn-outline btn-sm">Descargar imagen (Instagram)</a>
                    <a href="https://wa.me/?text={{ rawurlencode($textoCompartir.' '.$urlPagina) }}" target="_blank" rel="noopener" class="btn btn-whatsapp btn-sm">WhatsApp</a>
                    <a href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($urlPagina) }}" target="_blank" rel="noopener" class="btn btn-facebook btn-sm">Facebook</a>
                    <a href="https://twitter.com/intent/tweet?text={{ rawurlencode($textoCompartir) }}&url={{ rawurlencode($urlPagina) }}" target="_blank" rel="noopener" class="btn btn-x btn-sm">X</a>
                    <button type="button" class="btn btn-outline btn-sm" data-copiar="{{ $urlPagina }}">Copiar enlace</button>
                </div>
                <p class="xs muted mt-1 mb-0">Al compartir el enlace en WhatsApp o Facebook se muestra esta tarjeta como vista previa.</p>
            @else
                <p class="small muted mb-0">Para compartirla, la página del servicio debe estar publicada (se publica con la solicitud aprobada).</p>
            @endif
        </div>
    </div>
</div>
