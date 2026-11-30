@extends('layouts.app')
@section('titulo', 'Pago en línea')
@section('subtitulo', 'Le estamos llevando al formulario seguro de Webpay (Transbank)')

@section('contenido')
<div class="card" style="max-width:560px">
    <div class="card-body text-center">
        <p class="mb-1">Pago de <strong>{{ clp($pago->monto) }}</strong> al contrato <strong>{{ $pago->contrato->numero }}</strong></p>
        <p class="small muted">Orden de compra {{ $pago->orden_compra }}</p>
        <form method="POST" action="{{ $url }}" id="form-webpay">
            <input type="hidden" name="token_ws" value="{{ $token }}">
            <button class="btn btn-primary">Continuar a Webpay</button>
        </form>
        <p class="xs muted mt-2 mb-0">Si no avanza solo en unos segundos, presione «Continuar a Webpay». Los datos de su tarjeta se ingresan en el sitio de Transbank, nunca en el de la funeraria.</p>
    </div>
</div>
<script>setTimeout(function () { document.getElementById('form-webpay').submit(); }, 400);</script>
@endsection
