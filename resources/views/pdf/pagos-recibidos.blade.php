<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8">@include('pdf._estilos')</head>
<body>
@include('pdf._cabecera', ['titulo' => 'Registro de pagos recibidos', 'numero' => $desde->format('d/m/Y').' al '.$hasta->format('d/m/Y')])

<h3>Quién ha pagado</h3>
<table class="grid">
    <tr><th>#</th><th>Familia</th><th>Pagado por</th><th>RUT</th><th class="r">Pagos</th><th class="r">Total pagado</th><th>Último</th><th class="r">Saldo</th></tr>
    @forelse ($resumen->values() as $i => $p)
        <tr><td>{{ $i + 1 }}</td><td>{{ $p['familia'] }}</td><td>{{ $p['contratante'] }}</td><td>{{ $p['rut'] }}</td>
            <td class="r">{{ $p['n'] }}</td><td class="r">{{ clp($p['total']) }}</td><td>{{ $p['ultimo'] }}</td><td class="r">{{ clp($p['saldo']) }}</td></tr>
    @empty
        <tr><td colspan="8">No se recibieron pagos en el período.</td></tr>
    @endforelse
    <tr class="tot"><td colspan="4">Total recibido</td><td class="r">{{ $resumen->sum('n') }}</td><td class="r">{{ clp($resumen->sum('total')) }}</td><td colspan="2"></td></tr>
</table>

<h3>Detalle de cada pago</h3>
<table class="grid">
    <tr><th>Fecha</th><th>Comprobante</th><th>Familia</th><th>Contrato</th><th>Medio</th><th class="r">Monto</th></tr>
    @foreach ($abonos as $a)
        <tr>
            <td>{{ $a->fecha->format('d/m/Y') }}</td>
            <td>{{ $a->numero_comprobante }}</td>
            <td>{{ $a->contrato->solicitud->cliente->nombre_familia }}</td>
            <td>{{ $a->contrato->numero }}</td>
            <td>{{ $a->nombreMedio() }}{{ $a->referencia ? ' · '.$a->referencia : '' }}</td>
            <td class="r">{{ clp($a->monto) }}</td>
        </tr>
    @endforeach
</table>

<table class="firma">
    <tr><td></td><td>@include('pdf._firma', ['firmante' => $emisor])</td></tr>
</table>
</body></html>
