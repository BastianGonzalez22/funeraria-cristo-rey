@extends('layouts.app')
@section('titulo', 'Boletas electrónicas')
@section('subtitulo', 'Una boleta por cada pago registrado, con el formato del SII (simulación sin validez tributaria)')
@section('acciones')
    <a href="{{ route('boletas.exportar', ['desde' => $desde->format('Y-m-d'), 'hasta' => $hasta->format('Y-m-d')]) }}" class="btn btn-outline">Libro de boletas (Excel)</a>
    <a href="#emisor" class="btn btn-outline">Datos del emisor</a>
@endsection

@section('contenido')
@if (! $activa)
    <div class="aviso aviso-warn">La emisión automática de boletas está desactivada. Actívela en «Datos del emisor».</div>
@endif
@if ($pendientes)
    <div class="aviso aviso-warn flex between">
        <span>Hay <strong>{{ $pendientes }}</strong> pago(s) registrados sin boleta (anteriores a esta función).</span>
        <form method="POST" action="{{ route('boletas.pendientes') }}" class="inline">@csrf<button class="btn btn-primary btn-sm">Emitir boletas pendientes</button></form>
    </div>
@endif

<div class="card">
    <div class="card-body">
        <form method="GET" class="filtros">
            <div class="campo"><label>Desde</label><input class="input" type="date" name="desde" value="{{ $desde->format('Y-m-d') }}"></div>
            <div class="campo"><label>Hasta</label><input class="input" type="date" name="hasta" value="{{ $hasta->format('Y-m-d') }}"></div>
            <div class="campo"><label>Estado</label>
                <select class="input" name="estado"><option value="">Todos</option>
                    @foreach (\App\Models\Boleta::ESTADOS as $k => $v)<option value="{{ $k }}" @selected(request('estado') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="campo"><label>Buscar</label><input class="input" name="q" value="{{ request('q') }}" placeholder="Folio o receptor"></div>
            <button class="btn btn-primary">Filtrar</button>
        </form>
    </div>
</div>

<div class="grid-4 mb-3">
    <div class="kpi"><div class="lbl">Boletas válidas</div><div class="val">{{ $totales['n'] }}</div></div>
    <div class="kpi"><div class="lbl">Total vendido</div><div class="val">{{ clp($totales['total']) }}</div></div>
    <div class="kpi"><div class="lbl">Neto</div><div class="val">{{ clp($totales['neto']) }}</div>@if ($totales['exento'])<div class="det muted">Exento {{ clp($totales['exento']) }}</div>@endif</div>
    <div class="kpi"><div class="lbl">IVA débito</div><div class="val">{{ clp($totales['iva']) }}</div></div>
</div>

<div class="card">
    <div class="card-header"><h2>Boletas emitidas</h2><span class="meta">{{ $boletas->total() }} en el período</span></div>
    <div class="card-body p0 tabla-wrap">
        <table class="tabla">
            <thead><tr><th>Folio</th><th>Fecha</th><th>Receptor</th><th>Contrato / pago</th><th class="text-right">Neto</th><th class="text-right">IVA</th><th class="text-right">Total</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($boletas as $b)
                <tr @class(['muted' => $b->estado === 'anulada'])>
                    <td class="strong nowrap">{{ $b->tipo_dte }} · N° {{ $b->folio }}</td>
                    <td class="nowrap">{{ $b->fecha_emision->format('d/m/Y H:i') }}</td>
                    <td>{{ $b->nombre_receptor }}<div class="xs muted">{{ $b->rut_receptor }}</div></td>
                    <td class="small">{{ $b->abono?->contrato?->numero }}<div class="xs muted">{{ $b->abono?->numero_comprobante }} · {{ $b->abono?->nombreMedio() }}</div></td>
                    <td class="text-right">{{ clp($b->neto ?: $b->exento) }}</td>
                    <td class="text-right">{{ clp($b->iva) }}</td>
                    <td class="text-right strong">{{ clp($b->total) }}</td>
                    <td><x-estado :valor="$b->estado === 'anulada' ? 'anulado' : 'registrado'" :texto="$b->nombreEstado()" />@if ($b->track_id)<div class="xs muted">Track {{ $b->track_id }}</div>@endif</td>
                    <td class="nowrap"><a href="{{ route('boletas.pdf', $b) }}" target="_blank" class="btn btn-outline btn-xs">PDF</a> <a href="{{ route('boletas.xml', $b) }}" class="btn btn-outline btn-xs">XML</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted text-center">No hay boletas en el período.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($boletas->hasPages())<div class="card-body">{{ $boletas->links() }}</div>@endif
</div>

<div class="card" id="emisor">
    <div class="card-header"><h2>Datos del emisor</h2><span class="meta">Aparecen en cada boleta</span></div>
    <div class="card-body">
        <form method="POST" action="{{ route('boletas.configurar') }}" class="form-grid cols-3">
            @csrf
            <div class="campo full"><label class="check"><input type="checkbox" name="sii_activo" value="1" @checked($activa)> Emitir automáticamente una boleta por cada pago registrado</label></div>
            <div class="campo"><label>RUT de la empresa *</label><input class="input" name="sii_rut" required value="{{ old('sii_rut', $emisor['rut']) }}" data-rut></div>
            <div class="campo"><label>Razón social *</label><input class="input" name="sii_razon_social" required value="{{ old('sii_razon_social', $emisor['razon_social']) }}"></div>
            <div class="campo"><label>Giro *</label><input class="input" name="sii_giro" required value="{{ old('sii_giro', $emisor['giro']) }}"></div>
            <div class="campo"><label>Dirección *</label><input class="input" name="sii_direccion" required value="{{ old('sii_direccion', $emisor['direccion']) }}"></div>
            <div class="campo"><label>Comuna *</label><input class="input" name="sii_comuna" required value="{{ old('sii_comuna', $emisor['comuna']) }}"></div>
            <div class="campo"><label>Código de actividad (Acteco)</label><input class="input" name="sii_acteco" value="{{ old('sii_acteco', $emisor['acteco']) }}"><div class="ayuda">960310 = servicios funerarios.</div></div>
            <div class="campo"><label>Resolución SII</label><input class="input" name="sii_resolucion" value="{{ old('sii_resolucion', $emisor['resolucion']) }}" placeholder="Ej: 80 de 2014"></div>
            <div class="campo"><label>Oficina SII</label><input class="input" name="sii_oficina" value="{{ old('sii_oficina', $emisor['oficina']) }}"></div>
            <div class="campo"><label>Tipo de boleta *</label>
                <select class="input" name="sii_tipo">
                    <option value="afecta" @selected($emisor['tipo'] === 'afecta')>Afecta a IVA (DTE 39)</option>
                    <option value="exenta" @selected($emisor['tipo'] === 'exenta')>Exenta (DTE 41)</option>
                </select><div class="ayuda">Confírmelo con su contador.</div></div>
            <div class="campo full form-acciones" style="justify-content:flex-start"><button class="btn btn-primary">Guardar datos del emisor</button></div>
        </form>
        <p class="xs muted mb-0">Simulación: para emitir boletas reales se necesita el certificado digital de la empresa, los folios autorizados (CAF) y un proveedor de facturación electrónica. El sistema ya genera el folio, los montos y el XML con la estructura del SII, listos para conectar a ese proveedor.</p>
    </div>
</div>
@endsection
