@extends('layouts.app')
@section('titulo', 'Configuración del sitio')
@section('subtitulo', 'Imagen del ingreso al sistema, portada del sitio y textos')

@section('contenido')
<form method="POST" action="{{ route('configuracion.guardar') }}" enctype="multipart/form-data">
    @csrf
    <div class="grid-2">
        @foreach ($imagenes as $clave => $img)
            <div class="card">
                <div class="card-header"><h2>{{ $img['titulo'] }}</h2>
                    @if ($img['url'])<span class="badge b-ok">Imagen personalizada</span>@else<span class="badge b-neutral">{{ $clave === 'firma_imagen' ? 'Sin firma (línea en blanco)' : 'Fondo por defecto' }}</span>@endif</div>
                <div class="card-body">
                    <div id="previa-{{ $clave }}" style="height:180px;border-radius:10px;margin-bottom:10px;background-size:{{ $clave === 'firma_imagen' ? 'contain' : 'cover' }};background-repeat:no-repeat;background-position:center;{{ $clave === 'firma_imagen' ? 'background-color:#fff;border:1px dashed #d9d3cb;' : '' }}{{ $img['url'] ? "background-image:url('{$img['url']}')" : ($clave === 'firma_imagen' ? '' : 'background-image:linear-gradient(135deg,#3a2e24,#1f1b18)') }}"></div>
                    <input class="input" type="file" name="{{ $clave }}" accept="image/*" data-previa-fondo="#previa-{{ $clave }}">
                    <div class="ayuda">@switch($clave)
                        @case('login_imagen') Se muestra a la derecha de la pantalla de ingreso. Recomendado: horizontal, 1600 × 1200 px. @break
                        @case('portada_imagen') Fondo de la portada del sitio público. Recomendado: 1920 × 800 px. @break
                        @default Firma escaneada o timbre de la funeraria; aparece sobre la línea de firma del comprobante, contrato y finiquito. Recomendado: PNG con fondo transparente, máx. 2 MB.
                    @endswitch Para cambiarla, elija otra y presione Guardar.</div>
                    @if ($img['url'])
                        <button type="submit" name="quitar[]" value="{{ $clave }}" class="btn btn-danger btn-sm mt-2" formnovalidate onclick="return confirm('¿Eliminar esta imagen?')">Eliminar imagen</button>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
    <div class="card">
        <div class="card-header"><h2>Textos</h2></div>
        <div class="card-body form-grid">
            <div class="campo"><label>Frase sobre la imagen del login</label><input class="input" name="login_texto" value="{{ $login_texto }}" maxlength="200"></div>
            <div class="campo"><label>Título de la portada</label><input class="input" name="portada_titulo" value="{{ $portada_titulo }}" maxlength="150"></div>
        </div>
    </div>
    <div class="form-acciones"><a href="{{ route('login') }}" target="_blank" class="btn btn-outline" onclick="return confirm('Se abrirá el login en otra pestaña; como ya tiene sesión, puede redirigirlo al panel.')">Ver login</a><button class="btn btn-primary">Guardar</button></div>
</form>

<div class="card mt-3" id="bodega">
    <div class="card-header"><h2>Bodega de urnas</h2><span class="meta">Hoy hay {{ $enBodega }} urnas en bodega</span></div>
    <div class="card-body">
        <form method="POST" action="{{ route('configuracion.bodega') }}" class="filtros">
            @csrf
            <div class="campo"><label>Capacidad máxima (urnas)</label><input class="input" type="number" name="bodega_capacidad" min="{{ max(1, $enBodega) }}" max="1000" value="{{ old('bodega_capacidad', $capacidad) }}" required></div>
            <button class="btn btn-primary">Guardar</button>
        </form>
        <p class="small muted mb-0">Limita cuántas urnas se pueden ingresar en compras y reposición. El dueño maneja un stock de aproximadamente 50 urnas.</p>
    </div>
</div>

<div class="card mt-3" id="webpay">
    <div class="card-header"><h2>Pago en línea · Webpay Plus</h2>
        @if ($webpay['activo'])<span class="badge b-ok">Activo · {{ $webpay['ambiente'] === 'produccion' ? 'Producción (cobros reales)' : 'Pruebas' }}</span>@else<span class="badge b-neutral">Desactivado</span>@endif</div>
    <div class="card-body">
        <p class="small muted mt-0">Las familias pagan su saldo con tarjeta desde «Mis pagos». Cuando Transbank autoriza el pago, el abono se registra solo, con el código de autorización, y se descuenta del saldo.
            Para cobros reales, la funeraria contrata Webpay Plus en transbank.cl y recibe su <strong>código de comercio</strong> y su <strong>llave secreta</strong>.</p>
        <form method="POST" action="{{ route('configuracion.webpay') }}" class="form-grid cols-3">
            @csrf
            <div class="campo full"><label class="check"><input type="checkbox" name="webpay_activo" value="1" @checked(old('webpay_activo', $webpay['activo']))> Mostrar el botón «Pagar con Webpay» a las familias</label></div>
            <div class="campo"><label>Ambiente</label>
                <select class="input" name="webpay_ambiente">
                    <option value="integracion" @selected(old('webpay_ambiente', $webpay['ambiente']) === 'integracion')>Integración (pruebas, sin cobros)</option>
                    <option value="produccion" @selected(old('webpay_ambiente', $webpay['ambiente']) === 'produccion')>Producción (cobros reales)</option>
                </select></div>
            <div class="campo"><label>Código de comercio</label>
                <input class="input" name="webpay_codigo_comercio" value="{{ old('webpay_codigo_comercio', $webpay['codigo']) }}" inputmode="numeric" maxlength="12" placeholder="Ej: 597012345678">
                <div class="ayuda">En pruebas puede dejarlo vacío: se usa el comercio de prueba de Transbank (597055555532).</div></div>
            <div class="campo"><label>Llave secreta (API Key Secret)</label>
                <input class="input" type="password" name="webpay_llave" autocomplete="new-password" maxlength="200" placeholder="{{ $webpay['tiene_llave'] ? '•••••••• (guardada; escriba solo para cambiarla)' : 'Pegue la llave que entrega Transbank' }}">
                <div class="ayuda">Se guarda cifrada y no se vuelve a mostrar.</div>
                @if ($webpay['tiene_llave'])<label class="check small mt-1"><input type="checkbox" name="webpay_quitar_llave" value="1"> Borrar la llave guardada</label>@endif</div>
            <div class="campo full form-acciones" style="justify-content:flex-start">
                <button class="btn btn-primary">Guardar Webpay</button>
                <button class="btn btn-outline" formaction="{{ route('configuracion.webpay.probar') }}" formnovalidate title="Prueba la configuración ya guardada">Probar conexión</button>
                @if ($webpay['activo'] && $webpay['prueba'])<span class="small muted">Usando las credenciales públicas de prueba de Transbank.</span>@endif
            </div>
        </form>
        <p class="xs muted mb-0">Tarjeta de prueba: VISA 4051 8856 0044 6623, CVV 123, cualquier fecha futura. En la autenticación del banco de prueba: RUT 11.111.111-1, clave 123.</p>
    </div>
</div>

<div class="card mt-3" id="lugares">
    <div class="card-header"><h2>Cementerios y crematorios</h2><span class="meta">Se ofrecen en las solicitudes según el destino final</span></div>
    <div class="card-body p0 tabla-wrap">
        <table class="tabla">
            <thead><tr><th>Tipo</th><th>Nombre</th><th>Dirección</th><th>Comuna</th><th>Cercanía</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($lugares as $l)
                <tr class="{{ $l->activo ? '' : 'muted' }}">
                    <td>{{ \App\Models\LugarDestino::TIPOS[$l->tipo] }}</td>
                    <td class="strong">{{ $l->nombre }}</td>
                    <td>{{ $l->direccion ?: '—' }}</td>
                    <td>{{ $l->comuna }}</td>
                    <td>{{ $l->orden }}</td>
                    <td>@if ($l->activo)<span class="badge b-ok">Visible</span>@else<span class="badge b-neutral">Oculto</span>@endif</td>
                    <td class="nowrap">
                        <form method="POST" action="{{ route('configuracion.lugares.alternar', $l) }}" class="inline">@csrf @method('PATCH')<button class="btn btn-outline btn-xs">{{ $l->activo ? 'Ocultar' : 'Mostrar' }}</button></form>
                        <form method="POST" action="{{ route('configuracion.lugares.eliminar', $l) }}" class="inline" data-confirmar="¿Eliminar {{ $l->nombre }} de la lista?">@csrf @method('DELETE')<button class="btn btn-danger btn-xs">×</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">Aún no hay lugares registrados.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body">
        <h3 class="mt-0">Agregar</h3>
        <form method="POST" action="{{ route('configuracion.lugares.guardar') }}" class="form-grid cols-3">
            @csrf
            <div class="campo"><label>Tipo *</label><select class="input" name="tipo" required>@foreach (\App\Models\LugarDestino::TIPOS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
            <div class="campo"><label>Nombre *</label><input class="input" name="nombre" required maxlength="120" placeholder="Ej: Crematorio …"></div>
            <div class="campo"><label>Comuna *</label><input class="input" name="comuna" required maxlength="60" value="Temuco"></div>
            <div class="campo"><label>Dirección</label><input class="input" name="direccion" maxlength="120"></div>
            <div class="campo"><label>Teléfono</label><input class="input" name="telefono" maxlength="30"></div>
            <div class="campo"><label>Cercanía (orden)</label><input class="input" type="number" name="orden" min="0" max="999" value="50">
                <div class="ayuda">Número menor = aparece más arriba (más cerca de Temuco).</div></div>
            <div class="form-acciones full"><button class="btn btn-primary">Agregar a la lista</button></div>
        </form>
    </div>
</div>
@endsection
