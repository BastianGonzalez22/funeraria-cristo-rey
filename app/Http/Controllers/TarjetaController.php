<?php

namespace App\Http\Controllers;

use App\Models\Solicitud;
use App\Services\AuditService;
use App\Services\TarjetaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Tarjeta recordatorio para compartir en redes sociales: datos (foto, nacimiento,
 * frase) que editan la funeraria o la familia, e imagen PNG generada al vuelo.
 */
class TarjetaController extends Controller
{
    public function __construct(private TarjetaService $tarjetas)
    {
    }

    /** Imagen pública (vista previa al compartir el enlace y descarga para redes). */
    public function publica(Request $request, string $token)
    {
        $s = Solicitud::where('token_publico', $token)->where('publicar_servicio', true)
            ->whereIn('estado', ['aprobada', 'finalizada'])->firstOrFail();

        return $this->responder($request, $s);
    }

    /** Vista previa desde el panel (aunque la página aún no esté publicada). */
    public function panel(Request $request, Solicitud $solicitud)
    {
        return $this->responder($request, $solicitud);
    }

    /** Vista previa desde el portal de la familia. */
    public function portal(Request $request, Solicitud $solicitud)
    {
        $this->esDeLaFamilia($request, $solicitud);

        return $this->responder($request, $solicitud);
    }

    public function guardar(Request $request, Solicitud $solicitud)
    {
        $this->actualizar($request, $solicitud);

        return redirect()->to(route('solicitudes.show', $solicitud).'#tarjeta')->with('ok', 'Tarjeta recordatorio actualizada.');
    }

    public function guardarPortal(Request $request, Solicitud $solicitud)
    {
        $this->esDeLaFamilia($request, $solicitud);
        $this->actualizar($request, $solicitud);

        return redirect()->to(route('portal.show', $solicitud).'#tarjeta')->with('ok', 'Tarjeta recordatorio actualizada.');
    }

    private function actualizar(Request $request, Solicitud $s): void
    {
        $d = $request->validate([
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'fecha_nacimiento' => ['nullable', 'date', 'before_or_equal:today'],
            'frase_recuerdo' => ['nullable', 'string', 'max:200'],
        ], [], ['foto' => 'foto', 'fecha_nacimiento' => 'fecha de nacimiento', 'frase_recuerdo' => 'frase']);

        $datos = [
            'fecha_nacimiento' => $d['fecha_nacimiento'] ?? null,
            'frase_recuerdo' => $d['frase_recuerdo'] ?? null,
        ];
        if ($request->hasFile('foto') || $request->boolean('quitar_foto')) {
            if ($s->foto_difunto_path) {
                Storage::disk('public')->delete($s->foto_difunto_path);
            }
            $datos['foto_difunto_path'] = $request->hasFile('foto') ? $request->file('foto')->store('difuntos', 'public') : null;
        }
        $s->update($datos);
        AuditService::registrar('tarjeta_recordatorio', "Tarjeta recordatorio actualizada ({$s->nombre_fallecido})", $s);
    }

    private function responder(Request $request, Solicitud $s)
    {
        abort_unless(function_exists('imagecreatetruecolor'), 503, 'El servidor no tiene la extensión GD de PHP.');
        $cabeceras = ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=600'];
        if ($request->boolean('descargar')) {
            $cabeceras['Content-Disposition'] = 'attachment; filename="recuerdo-'.Str::slug($s->nombre_fallecido).'.png"';
        }

        return response($this->tarjetas->png($s), 200, $cabeceras);
    }

    private function esDeLaFamilia(Request $request, Solicitud $s): void
    {
        $cliente = $request->user()->cliente;
        abort_unless($cliente && $s->cliente_id === $cliente->id, 403);
    }
}
