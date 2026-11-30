@extends('layouts.app')
@section('titulo', 'Salas de velatorio')
@section('subtitulo', 'Mantenedor de salas y ocupación de los próximos 7 días')
@section('acciones')
    <a href="#form-sala" class="btn btn-primary">+ Nueva sala</a>
@endsection

@section('contenido')
<div class="grid-4 mb-3">
    @foreach ($salas as $sala)
        @php $ahoraEn = ($reservas[$sala->id] ?? collect())->first(fn ($r) => $r->sala_desde <= $ahora && $r->sala_hasta > $ahora); @endphp
        <div class="kpi">
            <div class="lbl">{{ $sala->nombre }} · {{ $sala->capacidad }} personas</div>
            @if ($sala->estado !== 'disponible')
                <div class="val" style="font-size:18px">{{ $sala->nombreEstado() }}</div>
            @elseif ($ahoraEn)
                <div class="val text-bad" style="font-size:18px">Ocupada</div>
                <div class="det">{{ $ahoraEn->nombre_fallecido }} · hasta {{ $ahoraEn->sala_hasta->format('d/m H:i') }}</div>
            @else
                <div class="val text-ok" style="font-size:18px">Libre ahora</div>
            @endif
        </div>
    @endforeach
</div>

<div class="card">
    <div class="card-header"><h2>Ocupación</h2>
        <div class="flex">
            <a href="{{ route('salas.index', ['desde' => $inicio->copy()->subDays(7)->format('Y-m-d')]) }}" class="btn btn-outline btn-xs">‹ Semana anterior</a>
            <form method="GET" class="inline"><input class="input" type="date" name="desde" value="{{ $inicio->format('Y-m-d') }}" onchange="this.form.submit()" style="padding:4px 8px"></form>
            <a href="{{ route('salas.index', ['desde' => $inicio->copy()->addDays(7)->format('Y-m-d')]) }}" class="btn btn-outline btn-xs">Semana siguiente ›</a>
        </div></div>
    <div class="card-body p0 tabla-wrap">
        <table class="tabla agenda-salas">
            <thead><tr><th>Sala</th>@foreach ($dias as $dia)<th class="{{ $dia->isToday() ? 'dia-elegido' : '' }}">{{ ucfirst($dia->translatedFormat('D d/m')) }}</th>@endforeach</tr></thead>
            <tbody>
            @forelse ($salas as $sala)
                <tr>
                    <td class="strong nowrap">{{ $sala->nombre }}<div class="xs muted">{{ $sala->sucursal?->nombre ?? 'Todas las sucursales' }}</div></td>
                    @foreach ($dias as $dia)
                        @php $delDia = ($reservas[$sala->id] ?? collect())->filter(fn ($r) => $r->sala_desde < $dia->copy()->endOfDay() && $r->sala_hasta > $dia->copy()->startOfDay()); @endphp
                        <td class="{{ $dia->isToday() ? 'dia-elegido' : '' }}">
                            @if ($sala->estado !== 'disponible')
                                <span class="xs muted">{{ $sala->nombreEstado() }}</span>
                            @endif
                            @foreach ($delDia as $r)
                                <a href="{{ route('solicitudes.show', $r) }}" class="reserva-sala" title="{{ $r->cliente->nombre_familia }}">
                                    <strong>{{ \Illuminate\Support\Str::limit($r->nombre_fallecido, 18) }}</strong>
                                    <span>{{ $r->sala_desde->isSameDay($dia) ? $r->sala_desde->format('H:i') : '·' }}–{{ $r->sala_hasta->isSameDay($dia) ? $r->sala_hasta->format('H:i') : '·' }}</span>
                                </a>
                            @endforeach
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="8" class="muted text-center">Aún no hay salas. Cree la primera abajo.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body small muted">Las salas se reservan desde el detalle de cada solicitud («Sala de velatorio»). El sistema no permite dos velatorios en la misma sala a la misma hora.</div>
</div>

<div class="grid-2-1">
    <div class="card">
        <div class="card-header"><h2>Salas</h2><span class="meta">{{ $salas->count() }} registradas</span></div>
        <div class="card-body p0 tabla-wrap">
            <table class="tabla">
                <thead><tr><th>Sala</th><th class="text-right">Capacidad</th><th class="text-right">Precio ref.</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @foreach ($salas as $sala)
                    <tr>
                        <td><strong>{{ $sala->nombre }}</strong><div class="xs muted">{{ $sala->sucursal?->nombre ?? 'Todas' }}{{ $sala->equipamiento ? ' · '.$sala->equipamiento : '' }}</div></td>
                        <td class="text-right">{{ $sala->capacidad }}</td>
                        <td class="text-right">{{ $sala->precio ? clp($sala->precio) : 'Incluida' }}</td>
                        <td><x-estado :valor="$sala->estado === 'disponible' ? 'activo' : ($sala->estado === 'mantencion' ? 'pendiente' : 'inactivo')" :texto="$sala->nombreEstado()" /></td>
                        <td class="nowrap">
                            <a href="{{ route('salas.index', ['editar' => $sala->id]) }}#form-sala" class="btn btn-outline btn-xs">Editar</a>
                            <form method="POST" action="{{ route('salas.destroy', $sala) }}" class="inline" data-confirmar="¿Eliminar la sala {{ $sala->nombre }}?">@csrf @method('DELETE')<button class="btn btn-danger btn-xs">×</button></form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" id="form-sala">
        <div class="card-header"><h2>{{ $editar ? 'Editar '.$editar->nombre : 'Nueva sala' }}</h2></div>
        <div class="card-body">
            <form method="POST" action="{{ $editar ? route('salas.update', $editar) : route('salas.store') }}">
                @csrf @if ($editar) @method('PUT') @endif
                <div class="campo mb-2"><label>Nombre *</label><input class="input" name="nombre" maxlength="80" required value="{{ old('nombre', $editar?->nombre) }}" placeholder="Ej: Sala San José"></div>
                <div class="form-grid">
                    <div class="campo"><label>Capacidad (personas) *</label><input class="input" type="number" name="capacidad" min="1" required value="{{ old('capacidad', $editar?->capacidad ?? 40) }}"></div>
                    <div class="campo"><label>Precio referencial</label><input class="input" type="number" name="precio" min="0" value="{{ old('precio', $editar?->precio ?? 0) }}"><div class="ayuda">0 = incluida en el servicio.</div></div>
                    <div class="campo"><label>Sucursal</label>
                        <select class="input" name="sucursal_id"><option value="">Todas</option>
                            @foreach ($sucursales as $s)<option value="{{ $s->id }}" @selected(old('sucursal_id', $editar?->sucursal_id) == $s->id)>{{ $s->nombre }}</option>@endforeach</select></div>
                    <div class="campo"><label>Estado *</label>
                        <select class="input" name="estado">@foreach (\App\Models\SalaVelatorio::ESTADOS as $k => $v)<option value="{{ $k }}" @selected(old('estado', $editar?->estado ?? 'disponible') === $k)>{{ $v }}</option>@endforeach</select></div>
                </div>
                <div class="campo mb-2 mt-2"><label>Equipamiento</label><input class="input" name="equipamiento" maxlength="255" value="{{ old('equipamiento', $editar?->equipamiento) }}" placeholder="Cafetería, baño, estacionamiento…"></div>
                <div class="campo mb-2"><label>Descripción</label><input class="input" name="descripcion" maxlength="255" value="{{ old('descripcion', $editar?->descripcion) }}"></div>
                <div class="campo mb-2"><label>Orden en las listas</label><input class="input" type="number" name="orden" min="0" value="{{ old('orden', $editar?->orden ?? 0) }}"></div>
                <button class="btn btn-primary">{{ $editar ? 'Guardar cambios' : 'Crear sala' }}</button>
                @if ($editar)<a href="{{ route('salas.index') }}" class="btn btn-outline">Cancelar</a>@endif
            </form>
        </div>
    </div>
</div>
@endsection
