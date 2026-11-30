@extends('layouts.app')
@section('titulo', 'Reportes')
@section('subtitulo', 'Pagos recibidos, clientes que más compran, servicios, gastos y cobros · uso exclusivo del administrador')
@section('acciones')
    @php $q = ['desde' => $desde->format('Y-m-d'), 'hasta' => $hasta->format('Y-m-d')]; @endphp
    <a href="{{ route('reportes.exportar', $q) }}" class="btn btn-primary">Exportar (Excel/CSV)</a>
    <a href="{{ route('reportes.seremi', $q) }}" class="btn btn-outline">Nómina SEREMI</a>
@endsection

@section('contenido')
@php $q = ['desde' => $desde->format('Y-m-d'), 'hasta' => $hasta->format('Y-m-d')]; @endphp
<div class="card">
    <div class="card-body">
        <form method="GET" class="filtros">
            <div class="campo"><label>Desde</label><input class="input" type="date" name="desde" value="{{ $desde->format('Y-m-d') }}" required></div>
            <div class="campo"><label>Hasta</label><input class="input" type="date" name="hasta" value="{{ $hasta->format('Y-m-d') }}" required></div>
            <button class="btn btn-primary">Ver reporte</button>
            <span class="small muted">{{ (int) round($desde->copy()->startOfDay()->diffInDays($hasta->copy()->startOfDay())) + 1 }} día(s)</span>
        </form>
        <div class="presets">
            @foreach ($presets as $nombre => $par)
                @php [$pd, $ph] = $par; $activo = $pd->isSameDay($desde) && $ph->isSameDay($hasta); @endphp
                <a href="{{ route('reportes.index', ['desde' => $pd->format('Y-m-d'), 'hasta' => $ph->format('Y-m-d')]) }}" class="{{ $activo ? 'activo' : '' }}">{{ $nombre }}</a>
            @endforeach
        </div>
    </div>
</div>

<div class="grid-4 mb-3">
    <div class="kpi"><div class="lbl">Servicios realizados</div><div class="val">{{ $totalServicios }}</div><div class="det muted">Promedio esperado: {{ config('funeraria.promedio_servicios_mes') }} al mes</div></div>
    <div class="kpi"><div class="lbl">Vendido (contratos)</div><div class="val">{{ clp($vendido) }}</div><div class="det muted">Ticket promedio {{ clp($ticketPromedio) }}@if ($descuentos) · descuentos {{ clp($descuentos) }}@endif</div></div>
    <div class="kpi"><div class="lbl">Ingresos (abonos)</div><div class="val">{{ clp($ingresos) }}</div></div>
    <div class="kpi"><div class="lbl">Gastos</div><div class="val">{{ clp($totalGastos) }}</div></div>
</div>
<div class="aviso {{ $ingresos - $totalGastos < 0 ? 'aviso-warn' : 'aviso-ok' }} mb-3">
    Resultado del período (ingresos − gastos): <strong>{{ clp($ingresos - $totalGastos) }}</strong>
</div>

<div class="card">
    <div class="card-header"><h2>Clientes que más compran</h2><span class="meta">Por monto contratado entre el {{ $desde->format('d/m/Y') }} y el {{ $hasta->format('d/m/Y') }}</span></div>
    <div class="card-body p0 tabla-wrap">
        <table class="tabla ranking">
            <thead><tr><th>#</th><th>Familia</th><th class="text-right">Contratos</th><th class="text-right">Total comprado</th><th class="text-right">Pagado</th><th class="text-right">Saldo</th></tr></thead>
            <tbody>
            @forelse ($clientesTop as $c)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td><x-familia :cliente="$c['cliente']" /></td>
                    <td class="text-right">{{ $c['contratos'] }}</td>
                    <td class="text-right strong">{{ clp($c['total']) }}</td>
                    <td class="text-right">{{ clp($c['pagado']) }}</td>
                    <td class="text-right {{ $c['saldo'] ? 'text-bad' : '' }}">{{ clp($c['saldo']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted text-center">Sin contratos en el período.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2>Servicios por mes</h2><span class="meta">Últimos 12 meses — indicador principal del negocio</span></div>
    <div class="card-body">
        <div class="grafico">
            @foreach ($porMes as $i => $m)
                <div class="col {{ $loop->last ? 'actual' : '' }}">
                    <div class="n">{{ $m['total'] }}</div>
                    <div class="b" style="height: {{ round($m['total'] / $maxMes * 100) }}%"></div>
                    <div class="m">{{ $m['mes'] }}</div>
                </div>
            @endforeach
        </div>
    </div>
</div>

<div class="card" id="pagos-recibidos">
    <div class="card-header"><h2>Registro de pagos recibidos</h2>
        <div class="flex"><span class="meta">Quién le ha pagado a la funeraria · {{ $pagadores->count() }} familia(s) · {{ clp($pagadores->sum('total')) }}</span>
            <a href="{{ route('reportes.pagos.exportar', $q) }}" class="btn btn-outline btn-xs">Exportar Excel</a>
            <a href="{{ route('reportes.pagos.pdf', $q) }}" target="_blank" class="btn btn-outline btn-xs">PDF</a></div></div>
    <div class="card-body p0 tabla-wrap">
        <table class="tabla ranking">
            <thead><tr><th>#</th><th>Familia</th><th>Pagado por</th><th class="text-right">Pagos</th><th class="text-right">Total pagado</th><th>Medios</th><th>Último pago</th><th class="text-right">Saldo actual</th></tr></thead>
            <tbody>
            @forelse ($pagadores->take(15) as $p)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td><x-familia :cliente="$p['cliente']" /></td>
                    <td class="small">{{ $p['contratante'] }}<div class="xs muted">{{ $p['rut'] }}</div></td>
                    <td class="text-right">{{ $p['n'] }}</td>
                    <td class="text-right strong">{{ clp($p['total']) }}</td>
                    <td class="small">{{ $p['medios'] }}</td>
                    <td class="nowrap">{{ $p['ultimo'] }}</td>
                    <td class="text-right {{ $p['saldo'] ? 'text-bad' : 'text-ok' }}">{{ clp($p['saldo']) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted text-center">No se recibieron pagos en el período.</td></tr>
            @endforelse
            </tbody>
            @if ($pagadores->count() > 15)
                <tfoot><tr><td colspan="8" class="small muted">Se muestran las 15 familias que más pagaron. El Excel y el PDF incluyen todas, con el detalle de cada pago.</td></tr></tfoot>
            @endif
        </table>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header"><h2>Servicios más vendidos</h2><span class="meta">{{ $desde->format('d/m/Y') }} – {{ $hasta->format('d/m/Y') }}</span></div>
        <div class="card-body">
            @php $maxV = max(1, $masVendidos->max() ?? 1); @endphp
            @forelse ($masVendidos as $tipo => $n)
                <div class="barra-h"><span>{{ etiqueta('tipos_servicio', $tipo) }}</span><div class="barra"><span style="width: {{ round($n / $maxV * 100) }}%; background: var(--accent)"></span></div><strong>{{ $n }}</strong></div>
            @empty
                <p class="muted">Sin servicios en el período.</p>
            @endforelse
            @if ($porDestino->isNotEmpty())
                <p class="small muted mb-1 mt-2">Destino final:</p>
                @foreach ($porDestino as $d => $n)<div class="small">{{ etiqueta('destinos', $d) }} — <strong>{{ $n }}</strong></div>@endforeach
            @endif
            @if ($porSucursal->count() > 1)
                <p class="small muted mb-1 mt-2">Por sucursal:</p>
                @foreach ($porSucursal as $suc => $n)<div class="small">{{ $suc }} — <strong>{{ $n }}</strong></div>@endforeach
            @endif
            @if ($urnasMasVendidas->isNotEmpty())
                <p class="small muted mb-1 mt-2">Urnas más vendidas:</p>
                @foreach ($urnasMasVendidas as $u => $n)<div class="small">{{ $u }} — <strong>{{ $n }}</strong></div>@endforeach
            @endif
            @if ($convenios->isNotEmpty())
                <p class="small muted mb-1 mt-2">Instituciones con convenio que más compran:</p>
                @foreach ($convenios as $inst => $c)<div class="small">{{ $inst }} — <strong>{{ $c['n'] }}</strong> contrato(s) · {{ clp($c['total']) }}</div>@endforeach
            @endif
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h2>Ingresos por medio de pago</h2><span class="meta">Abonos confirmados</span></div>
        <div class="card-body">
            @php $maxI = max(1, $ingresosPorMedio->max() ?? 1); @endphp
            @forelse ($ingresosPorMedio as $medio => $monto)
                <div class="barra-h monto"><span>{{ config("funeraria.medios_pago_en_linea.$medio") ?? etiqueta('medios_pago', $medio) }}</span><div class="barra"><span style="width: {{ round($monto / $maxI * 100) }}%; background: var(--accent)"></span></div><strong>{{ clp($monto) }}</strong></div>
            @empty
                <p class="muted">Sin abonos en el período.</p>
            @endforelse
            @if ($gastosPorCategoria->isNotEmpty())
                <p class="small muted mb-1 mt-2">Gastos por categoría:</p>
                @foreach ($gastosPorCategoria as $cat => $monto)<div class="small">{{ etiqueta('categorias_gasto', $cat) }} — <strong>{{ clp($monto) }}</strong></div>@endforeach
            @endif
        </div>
    </div>
</div>

<div>
    <div class="card">
        <div class="card-header"><h2>Control de gastos</h2><span class="meta">Incluye compras de urnas y arriendos</span></div>
        <div class="card-body p0">
            <table class="tabla">
                <thead><tr><th>Fecha</th><th>Concepto</th><th>Categoría</th><th class="text-right">Monto</th><th></th></tr></thead>
                <tbody>
                @forelse ($gastos as $g)
                    <tr><td class="nowrap">{{ fecha($g->fecha, 'd M') }}</td><td>{{ $g->concepto }}</td><td class="small">{{ etiqueta('categorias_gasto', $g->categoria) }}</td><td class="text-right">{{ clp($g->monto) }}</td>
                        <td><form method="POST" action="{{ route('gastos.destroy', $g) }}" data-confirmar="¿Eliminar este gasto?">@csrf @method('DELETE')<button class="btn btn-danger btn-xs">×</button></form></td></tr>
                @empty
                    <tr><td colspan="5" class="muted text-center">Sin gastos registrados en el período.</td></tr>
                @endforelse
                </tbody>
                <tfoot><tr><td colspan="3">Total de gastos</td><td class="text-right">{{ clp($totalGastos) }}</td><td></td></tr></tfoot>
            </table>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('gastos.store') }}" class="filtros">@csrf
                <div class="campo"><label>Concepto</label><input class="input" name="concepto" required></div>
                <div class="campo"><label>Categoría</label><select class="input" name="categoria">@foreach (config('funeraria.categorias_gasto') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="campo" style="min-width:110px"><label>Monto</label><input class="input" type="number" name="monto" min="1" required></div>
                <div class="campo" style="min-width:130px"><label>Fecha</label><input class="input" type="date" name="fecha" value="{{ now()->format('Y-m-d') }}" required></div>
                <button class="btn btn-primary">Agregar</button>
            </form>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2>Seguimiento de cobros</h2><span class="meta">Contratos con saldo pendiente</span></div>
    <div class="card-body p0 tabla-wrap">
        <table class="tabla">
            <thead><tr><th>Familia</th><th>Contrato</th><th>Total</th><th>Abonado</th><th>Saldo</th><th>Vence</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($cobros as $c)
                <tr>
                    <td><x-familia :cliente="$c->solicitud->cliente" /></td><td>{{ $c->numero }}</td><td>{{ clp($c->monto_total) }}</td><td>{{ clp($c->totalAbonado()) }}</td>
                    <td class="strong">{{ clp($c->saldo_pendiente) }}</td><td class="nowrap">{{ fecha($c->fecha_vencimiento) }}</td><td><x-estado :valor="$c->estadoPago()" /></td>
                    <td><a class="btn btn-whatsapp btn-xs" target="_blank" href="{{ whatsapp_url($c->solicitud->cliente->telefono, 'Estimada familia, le recordamos que el contrato '.$c->numero.' mantiene un saldo de '.clp($c->saldo_pendiente).'. Ante cualquier consulta estamos disponibles. '.config('funeraria.nombre')) }}">Recordar</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted text-center">Sin saldos pendientes.</td></tr>
            @endforelse
            </tbody>
            <tfoot><tr><td colspan="4">Total por cobrar</td><td>{{ clp($cobros->sum('saldo_pendiente')) }}</td><td colspan="3"></td></tr></tfoot>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2>Boletas / comprobantes emitidos</h2><span class="meta">{{ $boletas->count() }} en el período</span></div>
    <div class="card-body p0 tabla-wrap">
        <table class="tabla">
            <thead><tr><th>N°</th><th>Fecha</th><th>Familia</th><th>Contrato</th><th>Medio</th><th class="text-right">Monto</th><th>Estado</th></tr></thead>
            <tbody>
            @forelse ($boletas as $b)
                <tr><td>@if ($b->numero_comprobante)<a href="{{ route('abonos.comprobante', $b) }}" target="_blank">{{ $b->numero_comprobante }}</a>@else<span class="muted">—</span>@endif</td><td>{{ fecha($b->fecha) }}</td><td><x-familia :cliente="$b->contrato->solicitud->cliente" /></td><td>{{ $b->contrato->numero }}</td><td>{{ $b->nombreMedio() }}</td><td class="text-right">{{ clp($b->monto) }}</td><td>@if ($b->estado === 'pendiente')<x-estado valor="pendiente" texto="Por confirmar" />@else<x-estado :valor="$b->estado" />@endif</td></tr>
            @empty
                <tr><td colspan="7" class="muted text-center">Sin comprobantes en el período.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
