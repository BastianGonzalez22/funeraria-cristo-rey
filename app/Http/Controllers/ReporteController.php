<?php

namespace App\Http\Controllers;

use App\Models\Abono;
use App\Models\Contrato;
use App\Models\Gasto;
use App\Models\Solicitud;
use App\Services\AuditService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Support\Excel;
use Symfony\Component\HttpFoundation\Response;

/** Reportes del administrador: servicios, gastos, cobros, boletas y SEREMI. */
class ReporteController extends Controller
{
    public function index(Request $request)
    {
        [$desde, $hasta] = $this->rango($request);

        // Servicios por mes: los 12 meses que terminan en el mes de "hasta"
        $porMes = collect(range(11, 0))->map(function ($i) use ($hasta) {
            $m = $hasta->copy()->startOfMonth()->subMonthsNoOverflow($i);

            return [
                'mes' => $m->translatedFormat('M y'),
                'total' => Solicitud::whereIn('estado', ['aprobada', 'finalizada'])
                    ->whereBetween('fecha_hora', [$m->copy()->startOfMonth(), $m->copy()->endOfMonth()])->count(),
            ];
        });

        $servicios = Solicitud::with(['urna', 'sucursal'])->whereIn('estado', ['aprobada', 'finalizada'])->whereBetween('fecha_hora', [$desde, $hasta])->get();
        $contratos = Contrato::with(['solicitud.cliente', 'convenio', 'abonosValidos'])->whereBetween('created_at', [$desde, $hasta])->get();
        $abonos = Abono::where('estado', 'registrado')->whereBetween('fecha', [$desde, $hasta])->get();
        $gastos = Gasto::whereBetween('fecha', [$desde, $hasta])->orderBy('fecha')->get();
        $ingresos = (int) $abonos->sum('monto');
        $totalGastos = (int) $gastos->sum('monto');
        $vendido = (int) $contratos->sum('monto_total');

        return view('reportes.index', [
            'desde' => $desde,
            'hasta' => $hasta,
            'presets' => $this->presets(),
            'porMes' => $porMes,
            'maxMes' => max(1, $porMes->max('total')),
            'totalServicios' => $servicios->count(),
            'masVendidos' => $servicios->groupBy('tipo_servicio')->map->count()->sortDesc(),
            'porDestino' => $servicios->groupBy('destino_final')->map->count()->sortDesc(),
            'porSucursal' => $servicios->groupBy(fn ($s) => $s->sucursal?->nombre ?? 'Sin sucursal')->map->count()->sortDesc(),
            'urnasMasVendidas' => $servicios->filter(fn ($s) => $s->urna)->groupBy(fn ($s) => $s->urna->codigo.' '.$s->urna->modelo)->map->count()->sortDesc()->take(5),
            'clientesTop' => $this->clientesQueMasCompran($contratos)->take(10),
            'pagadores' => $this->pagosRecibidos($desde, $hasta),
            'ingresosPorMedio' => $abonos->groupBy('medio_pago')->map->sum('monto')->sortDesc(),
            'vendido' => $vendido,
            'ticketPromedio' => $contratos->count() ? intdiv($vendido, $contratos->count()) : 0,
            'descuentos' => (int) $contratos->sum('descuento'),
            'gastos' => $gastos,
            'gastosPorCategoria' => $gastos->groupBy('categoria')->map->sum('monto')->sortDesc(),
            'totalGastos' => $totalGastos,
            'ingresos' => $ingresos,
            'cobros' => Contrato::with('solicitud.cliente')->conSaldo()->orderBy('fecha_vencimiento')->get(),
            'boletas' => Abono::with('contrato.solicitud.cliente')->whereBetween('fecha', [$desde, $hasta])->orderByDesc('fecha')->get(),
            'convenios' => $contratos->filter(fn ($c) => $c->convenio)->groupBy(fn ($c) => $c->convenio->institucion)
                ->map(fn ($g) => ['n' => $g->count(), 'total' => (int) $g->sum('monto_total')])->sortByDesc('total'),
        ]);
    }

    public function guardarGasto(Request $request)
    {
        $d = $request->validate([
            'concepto' => ['required', 'string', 'max:150'],
            'categoria' => ['required', Rule::in(array_keys(config('funeraria.categorias_gasto')))],
            'monto' => ['required', 'integer', 'min:1'],
            'fecha' => ['required', 'date'],
        ]);
        $g = Gasto::create($d + ['usuario_id' => $request->user()->id]);
        AuditService::registrar('gasto_registrado', "Gasto {$g->concepto} por ".clp($g->monto), $g);

        return back()->with('ok', 'Gasto registrado.');
    }

    public function eliminarGasto(Gasto $gasto)
    {
        AuditService::registrar('gasto_eliminado', "Eliminación del gasto {$gasto->concepto} (".clp($gasto->monto).')', $gasto, $gasto->toArray());
        $gasto->delete();

        return back()->with('ok', 'Gasto eliminado.');
    }

    /** Exporta servicios, clientes, abonos, gastos y pagos recibidos del período en CSV (se abre en Excel). */
    public function exportar(Request $request): Response
    {
        [$desde, $hasta] = $this->rango($request);
        $periodo = $desde->format('d/m/Y').' al '.$hasta->format('d/m/Y');

        return $this->csvSecciones("reporte-{$desde->format('Y-m-d')}-al-{$hasta->format('Y-m-d')}.csv", function ($out) use ($desde, $hasta, $periodo) {
            $out->agregar(['SERVICIOS DEL '.$periodo]);
            $out->agregar(['Código', 'Fecha', 'Familia', 'Servicio', 'Urna', 'Estado', 'Contrato', 'Total', 'Abonado', 'Saldo']);
            Solicitud::with(['cliente', 'urna', 'contrato'])->whereBetween('fecha_hora', [$desde, $hasta])->orderBy('fecha_hora')->each(function ($s) use ($out) {
                $out->agregar([
                    $s->codigo(), $s->fecha_hora->format('d/m/Y H:i'), $s->cliente->nombre_familia, $s->nombreServicio(),
                    $s->urna?->codigo, $s->nombreEstado(), $s->contrato?->numero,
                    $s->contrato?->monto_total, $s->contrato?->totalAbonado(), $s->contrato?->saldo_pendiente,
                ]);
            });
            $out->agregar([]);
            $out->agregar(['CLIENTES QUE MÁS COMPRAN']);
            $out->agregar(['N°', 'Familia', 'Contratante', 'Contratos', 'Total comprado', 'Total pagado', 'Saldo']);
            $contratos = Contrato::with(['solicitud.cliente', 'abonosValidos'])->whereBetween('created_at', [$desde, $hasta])->get();
            foreach ($this->clientesQueMasCompran($contratos)->values() as $i => $c) {
                $out->agregar([$i + 1, $c['familia'], $c['contratante'], $c['contratos'], $c['total'], $c['pagado'], $c['saldo']]);
            }
            $out->agregar([]);
            $out->agregar(['ABONOS / BOLETAS']);
            $out->agregar(['Comprobante', 'Fecha', 'Contrato', 'Familia', 'Medio', 'Monto', 'Estado']);
            Abono::with('contrato.solicitud.cliente')->whereBetween('fecha', [$desde, $hasta])->orderBy('fecha')->each(function ($a) use ($out) {
                $out->agregar([$a->numero_comprobante, $a->fecha->format('d/m/Y'), $a->contrato->numero, $a->contrato->solicitud->cliente->nombre_familia, $a->nombreMedio(), $a->monto, $a->estado]);
            });
            $out->agregar([]);
            $out->agregar(['GASTOS']);
            $out->agregar(['Fecha', 'Concepto', 'Categoría', 'Monto']);
            Gasto::whereBetween('fecha', [$desde, $hasta])->orderBy('fecha')->each(function ($g) use ($out) {
                $out->agregar([$g->fecha->format('d/m/Y'), $g->concepto, etiqueta('categorias_gasto', $g->categoria), $g->monto]);
            });
        }, 'Reporte del período', 'Período: '.$periodo);
    }

    /** Registro de pagos recibidos: quién le ha pagado a la funeraria (Excel/CSV). */
    public function pagosExportar(Request $request): Response
    {
        [$desde, $hasta] = $this->rango($request);
        AuditService::registrar('reporte_pagos', 'Exportación del registro de pagos recibidos del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y'));

        return $this->csvSecciones("pagos-recibidos-{$desde->format('Y-m-d')}-al-{$hasta->format('Y-m-d')}.csv", function ($out) use ($desde, $hasta) {
            $resumen = $this->pagosRecibidos($desde, $hasta);
            $out->agregar(['QUIÉN HA PAGADO (resumen por familia)']);
            $out->agregar(['N°', 'Familia', 'Pagado por (contratante)', 'RUT', 'Teléfono', 'N° de pagos', 'Total pagado', 'Medios de pago', 'Último pago', 'Saldo actual']);
            foreach ($resumen->values() as $i => $p) {
                $out->agregar([$i + 1, $p['familia'], $p['contratante'], $p['rut'], $p['telefono'], $p['n'], $p['total'], $p['medios'], $p['ultimo'], $p['saldo']]);
            }
            $out->agregar(['', 'TOTAL', '', '', '', $resumen->sum('n'), $resumen->sum('total')]);
            $out->agregar([]);
            $out->agregar(['DETALLE DE CADA PAGO']);
            $out->agregar(['Fecha', 'Comprobante', 'Familia', 'Pagado por', 'Contrato', 'Fallecido', 'Medio', 'N° operación / autorización', 'Monto', 'Recibido por']);
            foreach ($this->abonosRecibidos($desde, $hasta) as $a) {
                $cli = $a->contrato->solicitud->cliente;
                $out->agregar([
                    $a->fecha->format('d/m/Y'), $a->numero_comprobante, $cli->nombre_familia, $cli->nombre_contratante,
                    $a->contrato->numero, $a->contrato->solicitud->nombre_fallecido, $a->nombreMedio(), $a->referencia, $a->monto,
                    $a->esWebpay() ? 'Webpay (Transbank)' : ($a->confirmadoPor ?? $a->usuario)?->nombre,
                ]);
            }
        }, 'Registro de pagos recibidos', 'Del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y'));
    }

    /** Registro de pagos recibidos en PDF. */
    public function pagosPdf(Request $request)
    {
        [$desde, $hasta] = $this->rango($request);
        AuditService::registrar('reporte_pagos', 'PDF del registro de pagos recibidos del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y'));

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.pagos-recibidos', [
            'desde' => $desde,
            'hasta' => $hasta,
            'resumen' => $this->pagosRecibidos($desde, $hasta),
            'abonos' => $this->abonosRecibidos($desde, $hasta),
            'emisor' => $request->user()->nombre,
        ])->stream("pagos-recibidos-{$desde->format('Y-m-d')}-al-{$hasta->format('Y-m-d')}.pdf");
    }

    /** Nómina mensual de fallecidos para la SEREMI de Salud / Registro Civil. */
    public function seremi(Request $request): Response
    {
        [$desde, $hasta] = $this->rango($request);
        AuditService::registrar('nomina_seremi', 'Exportación de nómina SEREMI del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y'));

        return $this->csvSecciones("nomina-seremi-{$desde->format('Y-m-d')}-al-{$hasta->format('Y-m-d')}.csv", function ($out) use ($desde, $hasta) {
            $out->agregar(['N°', 'Nombre del fallecido', 'RUT', 'Fecha defunción', 'Fecha servicio', 'Contrato', 'Destino final', 'Cementerio / crematorio', 'Comuna destino', 'Traslado fuera de comuna', 'Permiso sanitario']);
            $i = 1;
            Solicitud::with('contrato')->whereIn('estado', ['aprobada', 'finalizada'])
                ->whereBetween('fecha_hora', [$desde, $hasta])->orderBy('fecha_hora')
                ->each(function ($s) use ($out, &$i) {
                    $out->agregar([
                        $i++, $s->nombre_fallecido, $s->rutFallecidoFormateado(), $s->fecha_defuncion?->format('d/m/Y'),
                        $s->fecha_hora->format('d/m/Y'), $s->contrato?->numero, etiqueta('destinos', $s->destino_final),
                        $s->cementerio_crematorio, $s->comuna_destino, $s->fuera_comuna ? 'Sí' : 'No',
                        etiqueta('estados_permiso', $s->permiso_sanitario),
                    ]);
                });
        }, 'Nómina de fallecidos (SEREMI de Salud)', 'Del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y'));
    }

    /** Período del reporte: desde/hasta; acepta también el antiguo ?mes=AAAA-MM. Por defecto, el mes en curso. */
    private function rango(Request $request): array
    {
        if (! $request->filled('desde') && ($mes = $this->mesValido($request->query('mes')))) {
            $inicio = Carbon::parse($mes.'-01');

            return [$inicio->copy()->startOfMonth(), $inicio->copy()->endOfMonth()];
        }

        return $this->rangoFechas($request, now()->startOfMonth(), now());
    }

    /** Accesos rápidos de período. */
    private function presets(): array
    {
        $hoy = now();
        $mesAnterior = $hoy->copy()->subMonthNoOverflow();

        return [
            'Este mes' => [$hoy->copy()->startOfMonth(), $hoy],
            'Mes anterior' => [$mesAnterior->copy()->startOfMonth(), $mesAnterior->copy()->endOfMonth()],
            'Últimos 30 días' => [$hoy->copy()->subDays(29), $hoy],
            'Últimos 3 meses' => [$hoy->copy()->subMonthsNoOverflow(2)->startOfMonth(), $hoy],
            'Este año' => [$hoy->copy()->startOfYear(), $hoy],
            'Año anterior' => [$hoy->copy()->subYear()->startOfYear(), $hoy->copy()->subYear()->endOfYear()],
        ];
    }

    /** Ranking de familias por monto contratado en el período (incluye lo pagado y el saldo). */
    private function clientesQueMasCompran($contratos)
    {
        return $contratos->filter(fn ($c) => $c->solicitud?->cliente)
            ->groupBy(fn ($c) => $c->solicitud->cliente_id)
            ->map(function ($grupo) {
                $cliente = $grupo->first()->solicitud->cliente;

                return [
                    'cliente' => $cliente,
                    'familia' => $cliente->nombre_familia,
                    'contratante' => $cliente->nombre_contratante,
                    'contratos' => $grupo->count(),
                    'total' => (int) $grupo->sum('monto_total'),
                    'pagado' => (int) $grupo->sum(fn ($c) => $c->abonosValidos->sum('monto')),
                    'saldo' => (int) $grupo->sum('saldo_pendiente'),
                ];
            })
            ->sortByDesc('total');
    }

    /** Abonos confirmados (dinero efectivamente recibido) en el período. */
    private function abonosRecibidos(Carbon $desde, Carbon $hasta)
    {
        return Abono::with(['contrato.solicitud.cliente', 'usuario', 'confirmadoPor'])
            ->where('estado', 'registrado')
            ->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])
            ->orderBy('fecha')->orderBy('id')
            ->get();
    }

    /** Quién ha pagado: total, cantidad y medios por familia, de mayor a menor. */
    private function pagosRecibidos(Carbon $desde, Carbon $hasta)
    {
        return $this->abonosRecibidos($desde, $hasta)
            ->groupBy(fn ($a) => $a->contrato->solicitud->cliente_id)
            ->map(function ($grupo) {
                $cli = $grupo->first()->contrato->solicitud->cliente;

                return [
                    'cliente' => $cli,
                    'familia' => $cli->nombre_familia,
                    'contratante' => $cli->nombre_contratante,
                    'rut' => $cli->rutFormateado(),
                    'telefono' => $cli->telefono,
                    'n' => $grupo->count(),
                    'total' => (int) $grupo->sum('monto'),
                    'medios' => $grupo->map(fn ($a) => $a->nombreMedio())->unique()->implode(', '),
                    'ultimo' => $grupo->max('fecha')->format('d/m/Y'),
                    'saldo' => (int) $grupo->map->contrato->unique('id')->sum('saldo_pendiente'),
                ];
            })
            ->sortByDesc('total');
    }

    /**
     * Reporte por secciones en Excel (.xlsx). El callback recibe un objeto con agregar(array):
     * una fila de una celda es un título de sección, la siguiente es el encabezado y luego los datos.
     * Sin la extensión zip, se entrega como CSV.
     */
    private function csvSecciones(string $nombre, callable $escribir, string $titulo = 'Reporte', ?string $subtitulo = null): Response
    {
        if (Excel::disponible()) {
            $excel = new Excel($titulo, $subtitulo ?? 'Funeraria Cristo Rey');
            $escribir($excel);

            return $excel->descargar(preg_replace('/\.csv$/', '.xlsx', $nombre));
        }

        return response()->streamDownload(function () use ($escribir) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel lea tildes
            $escribir(new class($out) {
                public function __construct(private $out) {}

                public function agregar(array $fila): void
                {
                    fputcsv($this->out, $fila, ';');
                }
            });
            fclose($out);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
