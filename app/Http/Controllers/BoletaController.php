<?php

namespace App\Http\Controllers;

use App\Models\Abono;
use App\Models\Ajuste;
use App\Models\Boleta;
use App\Services\AuditService;
use App\Services\BoletaService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** Boletas electrónicas (formato SII, simulado): listado, PDF, XML, libro de ventas y datos del emisor. */
class BoletaController extends Controller
{
    public function __construct(private BoletaService $boletas)
    {
    }

    public function index(Request $request)
    {
        [$desde, $hasta] = $this->rangoFechas($request, now()->startOfMonth());
        $q = Boleta::with('abono.contrato')->whereBetween('fecha_emision', [$desde, $hasta])
            ->when($request->query('estado'), fn ($w, $e) => $w->where('estado', $e))
            ->when(trim((string) $request->query('q')), fn ($w, $t) => $w->where(fn ($x) => $x->where('folio', $t)->orWhere('nombre_receptor', 'like', "%{$t}%")));
        $validas = (clone $q)->where('estado', '!=', 'anulada');

        return view('boletas.index', [
            'boletas' => (clone $q)->orderByDesc('fecha_emision')->orderByDesc('folio')->paginate(30)->withQueryString(),
            'desde' => $desde,
            'hasta' => $hasta,
            'totales' => [
                'n' => (clone $validas)->count(),
                'total' => (int) (clone $validas)->sum('total'),
                'neto' => (int) (clone $validas)->sum('neto'),
                'iva' => (int) (clone $validas)->sum('iva'),
                'exento' => (int) (clone $validas)->sum('exento'),
            ],
            'pendientes' => Abono::where('estado', 'registrado')->doesntHave('boleta')->count(),
            'emisor' => BoletaService::emisor(),
            'activa' => BoletaService::activa(),
        ]);
    }

    public function pdf(Boleta $boleta)
    {
        return $this->descargarPdf($boleta);
    }

    public function xml(Boleta $boleta)
    {
        return response(BoletaService::xmlParaDescarga($boleta), 200, [
            'Content-Type' => 'application/xml; charset=ISO-8859-1',
            'Content-Disposition' => "attachment; filename=\"DTE-{$boleta->tipo_dte}-{$boleta->folio}.xml\"",
        ]);
    }

    /** Emite la boleta de los pagos registrados antes de activar esta función. */
    public function emitirPendientes()
    {
        $n = 0;
        Abono::where('estado', 'registrado')->doesntHave('boleta')->orderBy('fecha')->orderBy('id')
            ->each(function (Abono $a) use (&$n) {
                if ($this->boletas->emitirPara($a)) {
                    $n++;
                }
            });
        AuditService::registrar('boletas_emitidas', "Emisión de {$n} boleta(s) pendientes");
        if (! BoletaService::activa()) {
            return back()->with('error', 'La emisión de boletas está desactivada: actívela en «Datos del emisor».');
        }
        if ($this->boletas->ultimoError) {
            return back()->with('error', "Se emitieron {$n} boleta(s). Error al emitir: {$this->boletas->ultimoError}");
        }

        return back()->with('ok', "Se emitieron {$n} boleta(s).");
    }

    /** Libro de ventas (boletas) del período en CSV. */
    public function exportar(Request $request)
    {
        [$desde, $hasta] = $this->rangoFechas($request, now()->startOfMonth());
        $filas = Boleta::whereBetween('fecha_emision', [$desde, $hasta])->orderBy('tipo_dte')->orderBy('folio')->get()
            ->map(fn (Boleta $b) => [
                $b->tipo_dte, $b->nombreTipo(), $b->folio, $b->fecha_emision->format('d/m/Y'), $b->rut_receptor, $b->nombre_receptor,
                $b->neto, $b->iva, $b->exento, $b->total, $b->nombreEstado(), $b->track_id,
            ]);

        return $this->csv("libro-boletas-{$desde->format('Y-m-d')}-al-{$hasta->format('Y-m-d')}.csv",
            ['Tipo DTE', 'Documento', 'Folio', 'Fecha', 'RUT receptor', 'Receptor', 'Neto', 'IVA', 'Exento', 'Total', 'Estado', 'Track ID'], $filas);
    }

    /** Datos del emisor (empresa) para las boletas. */
    public function configurar(Request $request)
    {
        $d = $request->validate([
            'sii_rut' => ['required', 'string', 'max:15'],
            'sii_razon_social' => ['required', 'string', 'max:100'],
            'sii_giro' => ['required', 'string', 'max:80'],
            'sii_direccion' => ['required', 'string', 'max:120'],
            'sii_comuna' => ['required', 'string', 'max:40'],
            'sii_acteco' => ['nullable', 'digits_between:5,6'],
            'sii_resolucion' => ['nullable', 'string', 'max:40'],
            'sii_oficina' => ['nullable', 'string', 'max:40'],
            'sii_tipo' => ['required', 'in:afecta,exenta'],
        ], [], ['sii_rut' => 'RUT de la empresa', 'sii_razon_social' => 'razón social', 'sii_giro' => 'giro']);
        foreach ($d as $clave => $valor) {
            Ajuste::guardar($clave, $valor);
        }
        Ajuste::guardar('sii_activo', $request->boolean('sii_activo') ? '1' : '0');
        AuditService::registrar('configuracion', 'Datos del emisor de boletas electrónicas actualizados');

        return redirect()->to(route('boletas.index').'#emisor')->with('ok', 'Datos del emisor guardados.');
    }

    public function descargarPdf(Boleta $boleta)
    {
        $boleta->loadMissing('abono.contrato.solicitud');

        return Pdf::loadView('pdf.boleta', [
            'b' => $boleta,
            'e' => BoletaService::emisor(),
            'timbre' => $this->boletas->timbrePng($boleta),
        ])->setPaper([0, 0, 300, 640])->stream("boleta-{$boleta->tipo_dte}-{$boleta->folio}.pdf");
    }
}
