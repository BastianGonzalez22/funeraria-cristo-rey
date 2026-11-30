<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8">
<style>
    @page { margin: 14px 14px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #111; }
    .caja-sii { border: 2px solid #c8102e; color: #c8102e; text-align: center; padding: 6px 4px; margin: 0 18px 8px; font-weight: bold; }
    .caja-sii div { margin: 2px 0; }
    .caja-sii .doc { font-size: 10px; }
    .centro { text-align: center; }
    .emisor { text-align: center; margin-bottom: 6px; }
    .emisor strong { font-size: 10px; }
    table { width: 100%; border-collapse: collapse; }
    .datos td { padding: 1px 0; vertical-align: top; }
    .datos td.k { width: 62px; color: #555; }
    .detalle { margin-top: 6px; border-top: 1px dashed #777; border-bottom: 1px dashed #777; }
    .detalle th { text-align: left; font-size: 7.5px; color: #555; padding: 3px 0; }
    .detalle td { padding: 3px 0; vertical-align: top; }
    .r { text-align: right; }
    .totales td { padding: 2px 0; }
    .totales .total td { font-size: 11px; font-weight: bold; border-top: 1px solid #111; padding-top: 4px; }
    .timbre { text-align: center; margin-top: 10px; }
    .timbre img { width: 230px; }
    .pie { text-align: center; font-size: 7px; color: #444; margin-top: 3px; }
    .prueba { text-align: center; font-size: 7.5px; color: #c8102e; font-weight: bold; margin-top: 8px; border: 1px dashed #c8102e; padding: 4px; }
    .anulada { text-align: center; font-size: 16px; color: #c8102e; font-weight: bold; border: 2px solid #c8102e; padding: 4px; margin: 6px 20px; }
</style></head>
<body>
<div class="caja-sii">
    <div>R.U.T.: {{ $e['rut'] }}</div>
    <div class="doc">{{ mb_strtoupper($b->nombreTipo()) }}</div>
    <div>N° {{ $b->folio }}</div>
</div>
<div class="centro" style="color:#c8102e;font-weight:bold;margin:-4px 0 8px">S.I.I. - {{ mb_strtoupper($e['oficina']) }}</div>

<div class="emisor">
    <strong>{{ $e['razon_social'] }}</strong><br>
    Giro: {{ $e['giro'] }}<br>
    {{ $e['direccion'] }}, {{ $e['comuna'] }}
</div>

@if ($b->estado === 'anulada')<div class="anulada">ANULADA</div>@endif

<table class="datos">
    <tr><td class="k">Fecha emisión</td><td>{{ $b->fecha_emision->format('d/m/Y H:i') }}</td></tr>
    <tr><td class="k">Señor(es)</td><td>{{ $b->nombre_receptor }}</td></tr>
    <tr><td class="k">RUT</td><td>{{ $b->rut_receptor }}</td></tr>
    @if ($b->abono)
        <tr><td class="k">Medio de pago</td><td>{{ $b->abono->nombreMedio() }}</td></tr>
        <tr><td class="k">Comprobante</td><td>{{ $b->abono->numero_comprobante }}</td></tr>
    @endif
</table>

<table class="detalle">
    <tr><th>Detalle</th><th class="r">Cant.</th><th class="r">Total</th></tr>
    <tr><td>{{ $b->detalle }}</td><td class="r">1</td><td class="r">{{ clp($b->total) }}</td></tr>
</table>

<table class="totales" style="margin-top:6px">
    @if ($b->tipo_dte === 39)
        <tr><td>Monto neto</td><td class="r">{{ clp($b->neto) }}</td></tr>
        <tr><td>IVA (19%)</td><td class="r">{{ clp($b->iva) }}</td></tr>
    @else
        <tr><td>Monto exento</td><td class="r">{{ clp($b->exento) }}</td></tr>
    @endif
    <tr class="total"><td>TOTAL</td><td class="r">{{ clp($b->total) }}</td></tr>
</table>
@if ($b->tipo_dte === 39)<p class="pie" style="text-align:left">El IVA de esta boleta es: {{ clp($b->iva) }}</p>@endif

<div class="timbre">
    @if ($timbre)<img src="data:image/png;base64,{{ $timbre }}" alt="Timbre electrónico">@endif
    <div class="pie">Timbre Electrónico SII<br>Res. {{ $e['resolucion'] }} · Verifique documento: www.sii.cl</div>
    @if ($b->track_id)<div class="pie">Track ID: {{ $b->track_id }}</div>@endif
</div>

<div class="prueba">DOCUMENTO DE PRUEBA · SIMULACIÓN DEL FORMATO SII<br>SIN VALIDEZ TRIBUTARIA</div>
</body></html>
