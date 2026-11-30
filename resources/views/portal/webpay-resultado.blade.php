@extends('layouts.app')
@section('titulo', 'Resultado del pago')
@section('subtitulo', 'Pago en línea con Webpay Plus')

@section('contenido')
@php $ok = $pago->estado === 'autorizado'; @endphp
<div class="card" style="max-width:640px">
    <div class="card-header" style="background: {{ $ok ? 'var(--ok-bg)' : 'var(--warn-bg)' }}">
        <h2>{{ $ok ? 'Pago realizado con éxito' : ($pago->estado === 'anulado' ? 'Pago cancelado' : ($pago->estado === 'iniciado' ? 'Pago en proceso' : 'Pago no realizado')) }}</h2>
        <x-estado :valor="$pago->estadoBadge()" :texto="$pago->nombreEstado()" />
    </div>
    <div class="card-body p0">
        <table class="tabla">
            <tr><td class="muted">Contrato</td><td class="strong">{{ $pago->contrato->numero }} · {{ $pago->contrato->solicitud->nombre_fallecido }}</td></tr>
            <tr><td class="muted">Monto</td><td class="strong">{{ clp($pago->monto) }}</td></tr>
            <tr><td class="muted">Orden de compra</td><td>{{ $pago->orden_compra }}</td></tr>
            @if ($ok)
                <tr><td class="muted">Código de autorización</td><td class="strong">{{ $pago->codigo_autorizacion }}</td></tr>
                <tr><td class="muted">Fecha y hora</td><td>{{ $pago->fecha_transaccion?->format('d/m/Y H:i') }}</td></tr>
                <tr><td class="muted">Tipo de pago</td><td>{{ $pago->nombreTipoPago() }}{{ $pago->cuotas > 1 ? ' · '.$pago->cuotas.' cuotas' : '' }}</td></tr>
                @if ($pago->tarjeta)<tr><td class="muted">Tarjeta</td><td>**** **** **** {{ $pago->tarjeta }}</td></tr>@endif
                <tr><td class="muted">Comercio</td><td>{{ config('funeraria.nombre') }}</td></tr>
            @endif
            @if ($pago->nota)<tr><td class="muted">Detalle</td><td>{{ $pago->nota }}</td></tr>@endif
        </table>
    </div>
    <div class="card-body">
        @if ($ok && $pago->abono)
            <p class="small mb-2">El abono quedó registrado y se descontó de su saldo. Saldo actual: <strong>{{ clp($pago->contrato->fresh()->saldo_pendiente) }}</strong>.</p>
            <a href="{{ route('portal.comprobante', $pago->abono) }}" target="_blank" class="btn btn-primary">Descargar comprobante PDF</a>
            @if ($pago->abono->boleta)<a href="{{ route('portal.boleta', $pago->abono) }}" target="_blank" class="btn btn-outline">Boleta electrónica</a>@endif
        @elseif ($ok)
            <div class="aviso aviso-warn small">El pago fue autorizado por Webpay; la funeraria lo aplicará a su contrato a la brevedad. Guarde el código de autorización.</div>
        @elseif ($pago->estado === 'rechazado')
            <p class="small">El banco no autorizó el cargo; no se realizó ningún cobro. Puede intentar con otra tarjeta o pagar por transferencia.</p>
        @endif
        <a href="{{ route('portal.pagos') }}" class="btn btn-outline">Volver a Mis pagos</a>
        @if ($pago->ambiente === 'integracion')
            <p class="xs muted mt-2 mb-0">Ambiente de pruebas de Transbank: no se realizan cobros reales.</p>
        @endif
    </div>
</div>
@endsection
