<?php

namespace App\Services;

use App\Models\Ajuste;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente de la API REST de Webpay Plus (Transbank), versión 1.2.
 * La cuenta del comercio (código de comercio y llave secreta) la asocia el
 * administrador en Configuración. En el ambiente de integración, si no se
 * ingresan credenciales, se usan las credenciales públicas de prueba de Transbank.
 *
 * Flujo: crear() → la familia paga en el formulario de Webpay → Webpay vuelve
 * a nuestra URL de retorno con token_ws → confirmar() → se registra el abono.
 */
class WebpayService
{
    private const RUTA = '/rswebpaytransaction/api/webpay/v1.2/transactions';

    public static function activo(): bool
    {
        return Ajuste::valor('webpay_activo') === '1';
    }

    public static function ambiente(): string
    {
        return Ajuste::valor('webpay_ambiente') === 'produccion' ? 'produccion' : 'integracion';
    }

    /** Credenciales efectivas: url base, código de comercio y llave secreta. */
    public static function credenciales(): array
    {
        $ambiente = self::ambiente();
        $codigo = trim((string) Ajuste::valor('webpay_codigo_comercio'));
        $llave = self::llaveGuardada();

        if ($ambiente === 'integracion' && ($codigo === '' || $llave === '')) {
            $codigo = config('funeraria.webpay.integracion.codigo_comercio');
            $llave = config('funeraria.webpay.integracion.llave');
        }

        return [
            'ambiente' => $ambiente,
            'url' => config("funeraria.webpay.{$ambiente}.url"),
            'codigo' => $codigo,
            'llave' => $llave,
        ];
    }

    public static function llaveGuardada(): string
    {
        $cifrada = Ajuste::valor('webpay_llave');
        if (! $cifrada) {
            return '';
        }
        try {
            return Crypt::decryptString($cifrada);
        } catch (\Throwable) {
            return '';
        }
    }

    /** Usa las credenciales de prueba de Transbank (sin llave propia) */
    public static function usaCredencialesDePrueba(): bool
    {
        $c = self::credenciales();

        return $c['codigo'] === config('funeraria.webpay.integracion.codigo_comercio');
    }

    /** @return array{token: string, url: string} */
    public function crear(string $ordenCompra, string $sesion, int $monto, string $urlRetorno): array
    {
        $datos = $this->enviar('iniciar el pago', fn () => $this->cliente()->post($this->base().self::RUTA, [
            'buy_order' => $ordenCompra,
            'session_id' => $sesion,
            'amount' => $monto,
            'return_url' => $urlRetorno,
        ]));
        if (empty($datos['token']) || empty($datos['url'])) {
            throw new DomainException('Webpay no entregó el token de la transacción. Intente nuevamente.');
        }

        return ['token' => $datos['token'], 'url' => $datos['url']];
    }

    /** Confirma (commit) la transacción una vez que la familia vuelve desde Webpay. */
    public function confirmar(string $token): array
    {
        return $this->enviar('confirmar el pago', fn () => $this->cliente()->withBody('', 'application/json')->put($this->base().self::RUTA.'/'.rawurlencode($token)));
    }

    /** Consulta el estado de una transacción (útil si la confirmación se interrumpió). */
    public function estado(string $token): array
    {
        return $this->enviar('consultar el pago', fn () => $this->cliente()->get($this->base().self::RUTA.'/'.rawurlencode($token)));
    }

    /** Una transacción está aprobada solo si Transbank responde AUTHORIZED con código 0. */
    public static function aprobada(array $r): bool
    {
        return ($r['status'] ?? null) === 'AUTHORIZED' && (int) ($r['response_code'] ?? -1) === 0;
    }

    private function cliente()
    {
        $c = self::credenciales();

        return Http::withHeaders([
            'Tbk-Api-Key-Id' => $c['codigo'],
            'Tbk-Api-Key-Secret' => $c['llave'],
        ])->acceptJson()->asJson()->connectTimeout(10)->timeout(30);
    }

    private function base(): string
    {
        return rtrim(self::credenciales()['url'], '/');
    }

    /** Ejecuta la llamada y convierte cualquier falla (red, credenciales, rechazo de la API) en un mensaje claro. */
    private function enviar(string $accion, callable $llamada): array
    {
        try {
            $r = $llamada();
        } catch (ConnectionException $e) {
            Log::warning("Webpay: sin conexión al {$accion}", ['error' => $e->getMessage()]);

            throw new DomainException("No se pudo conectar con Webpay para {$accion}. Revise la conexión a internet del servidor e intente nuevamente.");
        }

        return $this->verificar($r, $accion);
    }

    private function verificar(Response $r, string $accion): array
    {
        if ($r->successful()) {
            return $r->json() ?? [];
        }
        Log::warning("Webpay: error al {$accion}", ['http' => $r->status(), 'respuesta' => $r->body()]);
        $detalle = $r->json('error_message');

        throw new DomainException("No se pudo {$accion} con Webpay".($detalle ? ": {$detalle}" : " (código {$r->status()}).").' Si el problema continúa, use transferencia.');
    }
}
