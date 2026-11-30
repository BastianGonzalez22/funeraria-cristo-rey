<?php

namespace App\Http\Controllers;

use App\Models\SalaVelatorio;
use App\Models\Solicitud;
use App\Models\Sucursal;
use App\Services\AuditService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Mantenedor de salas de velatorio, agenda de ocupación y reserva de sala por servicio. */
class SalaController extends Controller
{
    public function index(Request $request)
    {
        $inicio = $this->fechaValida($request->query('desde')) ?? now()->startOfDay();
        $dias = collect(range(0, 6))->map(fn ($i) => $inicio->copy()->addDays($i));
        $fin = $inicio->copy()->addDays(7);
        $salas = SalaVelatorio::with('sucursal')->orderBy('orden')->orderBy('nombre')->get();

        $reservas = Solicitud::with('cliente')->whereNotNull('sala_id')->where('estado', '!=', 'rechazada')
            ->where('sala_desde', '<', $fin)->where('sala_hasta', '>', $inicio)->orderBy('sala_desde')->get()
            ->groupBy('sala_id');

        return view('salas.index', [
            'salas' => $salas,
            'dias' => $dias,
            'inicio' => $inicio,
            'reservas' => $reservas,
            'ahora' => now(),
            'sucursales' => Sucursal::orderBy('nombre')->get(),
            'editar' => $request->filled('editar') ? $salas->firstWhere('id', (int) $request->query('editar')) : null,
        ]);
    }

    public function store(Request $request)
    {
        $sala = SalaVelatorio::create($this->validar($request));
        AuditService::registrar('sala_creada', "Sala de velatorio creada: {$sala->nombre}", $sala);

        return redirect()->route('salas.index')->with('ok', "Sala «{$sala->nombre}» creada.");
    }

    public function update(Request $request, SalaVelatorio $sala)
    {
        $antes = $sala->only(['nombre', 'capacidad', 'precio', 'estado']);
        $sala->update($this->validar($request));
        AuditService::registrar('sala_modificada', "Sala de velatorio modificada: {$sala->nombre}", $sala, ['antes' => $antes, 'despues' => $sala->only(array_keys($antes))]);

        return redirect()->route('salas.index')->with('ok', "Sala «{$sala->nombre}» actualizada.");
    }

    public function destroy(SalaVelatorio $sala)
    {
        if (Solicitud::where('sala_id', $sala->id)->exists()) {
            return back()->with('error', 'La sala tiene servicios asociados; márquela como «Inactiva» en vez de eliminarla.');
        }
        AuditService::registrar('sala_eliminada', "Sala de velatorio eliminada: {$sala->nombre}", $sala);
        $sala->delete();

        return back()->with('ok', 'Sala eliminada.');
    }

    /** Reserva (o cambia) la sala de un servicio, sin choques de horario con otro velatorio. */
    public function reservar(Request $request, Solicitud $solicitud)
    {
        $d = $request->validate([
            'sala_id' => ['required', 'exists:salas_velatorio,id'],
            'sala_desde' => ['required', 'date'],
            'sala_hasta' => ['required', 'date', 'after:sala_desde'],
        ], ['sala_hasta.after' => 'El término del velatorio debe ser posterior al inicio.']);

        return $this->intentar(fn () => DB::transaction(function () use ($d, $request, $solicitud) {
                $sala = SalaVelatorio::whereKey($d['sala_id'])->lockForUpdate()->firstOrFail();
                if ($sala->estado !== 'disponible') {
                    throw new DomainException("La sala «{$sala->nombre}» está {$sala->nombreEstado()}.");
                }
                $desde = Carbon::parse($d['sala_desde']);
                $hasta = Carbon::parse($d['sala_hasta']);
                if ($desde->diffInHours($hasta) > 72) {
                    throw new DomainException('Un velatorio no puede durar más de 3 días.');
                }
                $choque = Solicitud::where('sala_id', $sala->id)->where('id', '!=', $solicitud->id)
                    ->where('estado', '!=', 'rechazada')
                    ->where('sala_desde', '<', $hasta)->where('sala_hasta', '>', $desde)
                    ->with('cliente')->first();
                if ($choque) {
                    throw new DomainException("La sala «{$sala->nombre}» ya está reservada para {$choque->nombre_fallecido} ({$choque->cliente->nombre_familia}) del "
                        .$choque->sala_desde->format('d/m H:i').' al '.$choque->sala_hasta->format('d/m H:i').'. Elija otra sala u otro horario.');
                }

                $datos = ['sala_id' => $sala->id, 'sala_desde' => $desde, 'sala_hasta' => $hasta];
                if ($request->boolean('usar_como_lugar', true)) {
                    $datos['lugar_velatorio'] = $sala->lugarTexto();
                }
                $solicitud->update($datos);
                AuditService::registrar('sala_reservada', "Sala {$sala->nombre} reservada para {$solicitud->codigo()} del {$desde->format('d/m H:i')} al {$hasta->format('d/m H:i')}", $solicitud);
        }), 'Sala de velatorio reservada.');
    }

    public function liberar(Solicitud $solicitud)
    {
        $nombre = $solicitud->sala?->nombre;
        $solicitud->update(['sala_id' => null, 'sala_desde' => null, 'sala_hasta' => null]);
        AuditService::registrar('sala_liberada', "Se liberó la sala {$nombre} del servicio {$solicitud->codigo()}", $solicitud);

        return back()->with('ok', 'Sala liberada.');
    }

    private function validar(Request $request): array
    {
        $d = $request->validate([
            'nombre' => ['required', 'string', 'max:80'],
            'sucursal_id' => ['nullable', 'exists:sucursales,id'],
            'capacidad' => ['required', 'integer', 'min:1', 'max:1000'],
            'precio' => ['nullable', 'integer', 'min:0'],
            'equipamiento' => ['nullable', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'estado' => ['required', Rule::in(array_keys(SalaVelatorio::ESTADOS))],
            'orden' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        $d['precio'] = (int) ($d['precio'] ?? 0);
        $d['orden'] = (int) ($d['orden'] ?? 0);

        return $d;
    }

    private function fechaValida(?string $v): ?Carbon
    {
        try {
            return $v && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? Carbon::createFromFormat('Y-m-d', $v)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
