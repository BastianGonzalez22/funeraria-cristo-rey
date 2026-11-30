<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Contrato;
use App\Models\PagoWebpay;
use App\Services\AuditService;
use App\Services\PagoService;
use App\Services\WebpayService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Pago en línea del saldo con Webpay Plus (Transbank).
 *  1. iniciar(): la familia elige contrato y monto → se crea la transacción y se
 *     redirige al formulario de pago de Webpay.
 *  2. retorno(): Webpay devuelve a la familia (token_ws, o TBK_* si canceló) →
 *     se confirma con Transbank y, si fue autorizado, se registra el abono con
 *     su código de autorización.
 *  3. resultado(): comprobante en pantalla con el detalle de la transacción.
 */
class WebpayController extends Controller
{
    public function __construct(private WebpayService $webpay)
    {
    }

    public function iniciar(Request $request)
    {
        abort_unless(WebpayService::activo(), 404);
        $d = $request->validate([
            'contrato_id' => ['required', 'exists:contratos,id'],
            'monto' => ['required', 'integer', 'min:1000'],
        ], ['monto.min' => 'El monto mínimo para pagar en línea es $1.000.']);

        $contrato = Contrato::findOrFail($d['contrato_id']);
        $cliente = $request->user()->cliente;
        abort_unless($cliente && $contrato->solicitud->cliente_id === $cliente->id, 403);

        $monto = (int) $d['monto'];
        $informado = (int) $contrato->abonos()->where('estado', 'pendiente')->sum('monto');
        $disponible = $contrato->saldo_pendiente - $informado;
        if ($contrato->estado !== 'vigente' || $disponible <= 0) {
            return back()->with('error', 'Este contrato no tiene saldo por pagar'.($informado ? ' (hay abonos informados en verificación).' : '.'));
        }
        if ($monto > $disponible) {
            return back()->withInput()->with('error', 'El monto supera el saldo por pagar ('.clp($disponible).').');
        }

        $pago = PagoWebpay::create([
            'contrato_id' => $contrato->id,
            'usuario_id' => $request->user()->id,
            'orden_compra' => 'CR'.now()->format('ymdHis').random_int(100, 999),
            'sesion' => 'U'.$request->user()->id.'-'.$contrato->id,
            'monto' => $monto,
            'ambiente' => WebpayService::ambiente(),
            'estado' => 'iniciado',
        ]);

        try {
            $tx = $this->webpay->crear($pago->orden_compra, $pago->sesion, $monto, route('webpay.retorno'));
        } catch (DomainException $e) {
            $pago->update(['estado' => 'error', 'nota' => mb_substr($e->getMessage(), 0, 255)]);

            return back()->withInput()->with('error', $e->getMessage());
        }
        $pago->update(['token' => $tx['token']]);
        AuditService::registrar('pago_webpay_iniciado', "La familia inició un pago Webpay de ".clp($monto)." al contrato {$contrato->numero}", $contrato, ['orden_compra' => $pago->orden_compra]);

        return view('portal.webpay-redirigir', ['url' => $tx['url'], 'token' => $tx['token'], 'pago' => $pago]);
    }

    /** URL de retorno de Webpay (GET o POST). Es pública: la sesión puede no viajar en la redirección. */
    public function retorno(Request $request, PagoService $pagos)
    {
        $token = (string) $request->input('token_ws');
        $tbkToken = (string) $request->input('TBK_TOKEN');
        $orden = (string) $request->input('TBK_ORDEN_COMPRA');

        $pago = match (true) {
            $tbkToken !== '' => PagoWebpay::where('token', $tbkToken)->orWhere('orden_compra', $orden)->first(),
            $token !== '' => PagoWebpay::where('token', $token)->first(),
            $orden !== '' => PagoWebpay::where('orden_compra', $orden)->first(),
            default => null,
        };
        abort_unless($pago, 404, 'No encontramos el pago. Si se realizó un cargo, contacte a la funeraria.');

        if ($pago->estado !== 'iniciado') {
            return redirect()->route('portal.webpay.resultado', $pago);   // recarga o doble retorno: ya procesado
        }
        if (! Auth::check() && $pago->usuario) {
            Auth::setUser($pago->usuario);                               // solo para atribuir la auditoría a la familia
        }

        if ($tbkToken !== '' || $token === '') {
            // Canceló en el formulario de Webpay (TBK_TOKEN) o se agotó el tiempo (solo TBK_ORDEN_COMPRA)
            $pago->update([
                'estado' => 'anulado',
                'nota' => $tbkToken !== '' ? 'La familia canceló el pago en Webpay.' : 'Se agotó el tiempo para pagar en Webpay.',
            ]);
            AuditService::registrar('pago_webpay_cancelado', "Pago Webpay {$pago->orden_compra} cancelado: {$pago->nota}", $pago->contrato);

            return redirect()->route('portal.webpay.resultado', $pago);
        }

        try {
            $r = $this->webpay->confirmar($token);
        } catch (DomainException $e) {
            // Si la confirmación falló (p. ej. ya se había confirmado), se consulta el estado real
            try {
                $r = $this->webpay->estado($token);
            } catch (DomainException) {
                $pago->update(['estado' => 'error', 'nota' => mb_substr($e->getMessage(), 0, 255)]);

                return redirect()->route('portal.webpay.resultado', $pago);
            }
        }

        $this->procesar($pago, $r, $pagos);

        return redirect()->route('portal.webpay.resultado', $pago);
    }

    public function resultado(Request $request, PagoWebpay $pago)
    {
        $cliente = $request->user()->cliente;
        abort_unless($pago->usuario_id === $request->user()->id || ($cliente && $pago->contrato->solicitud->cliente_id === $cliente->id), 403);

        return view('portal.webpay-resultado', ['pago' => $pago->load(['contrato.solicitud', 'abono'])]);
    }

    private function procesar(PagoWebpay $pago, array $r, PagoService $pagos): void
    {
        $datos = [
            'respuesta' => $r,
            'codigo_autorizacion' => $r['authorization_code'] ?? null,
            'tarjeta' => isset($r['card_detail']['card_number']) ? substr((string) $r['card_detail']['card_number'], -4) : null,
            'tipo_pago' => $r['payment_type_code'] ?? null,
            'cuotas' => $r['installments_number'] ?? null,
            'codigo_respuesta' => $r['response_code'] ?? null,
            'fecha_transaccion' => ! empty($r['transaction_date']) ? Carbon::parse($r['transaction_date'])->setTimezone(config('app.timezone')) : now(),
        ];

        $coincide = (int) ($r['amount'] ?? 0) === $pago->monto && ($r['buy_order'] ?? null) === $pago->orden_compra;
        if (! WebpayService::aprobada($r) || ! $coincide) {
            $pago->update($datos + [
                'estado' => 'rechazado',
                'nota' => $coincide ? 'Transacción rechazada por el banco emisor de la tarjeta.' : 'La respuesta de Webpay no coincide con el pago (monto u orden).',
            ]);
            AuditService::registrar('pago_webpay_rechazado', "Pago Webpay {$pago->orden_compra} rechazado (código {$datos['codigo_respuesta']})", $pago->contrato);

            return;
        }

        $pago->update($datos + ['estado' => 'autorizado']);
        try {
            $pagos->registrarWebpay($pago);
        } catch (DomainException $e) {
            // El cobro ya se hizo en Webpay: queda marcado para que la funeraria lo revise
            $pago->update(['nota' => mb_substr('Pagado en Webpay, pero no se pudo aplicar al contrato: '.$e->getMessage(), 0, 255)]);
            AuditService::registrar('pago_webpay_revision', "Pago Webpay {$pago->orden_compra} autorizado pero sin abono: {$e->getMessage()}", $pago->contrato);
        }
    }
}
