<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Intento de pago en línea con Webpay Plus. Si Transbank lo autoriza, genera un abono. */
class PagoWebpay extends Model
{
    protected $table = 'pagos_webpay';

    public const ESTADOS = [
        'iniciado' => 'En proceso',
        'autorizado' => 'Pagado',
        'rechazado' => 'Rechazado',
        'anulado' => 'Cancelado',
        'error' => 'Error',
    ];

    protected $fillable = [
        'contrato_id', 'usuario_id', 'abono_id', 'orden_compra', 'sesion', 'monto', 'token', 'ambiente',
        'estado', 'codigo_autorizacion', 'tarjeta', 'tipo_pago', 'cuotas', 'codigo_respuesta',
        'fecha_transaccion', 'nota', 'respuesta',
    ];

    protected function casts(): array
    {
        return [
            'monto' => 'integer',
            'cuotas' => 'integer',
            'codigo_respuesta' => 'integer',
            'fecha_transaccion' => 'datetime',
            'respuesta' => 'array',
        ];
    }

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(Contrato::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id')->withTrashed();
    }

    public function abono(): BelongsTo
    {
        return $this->belongsTo(Abono::class);
    }

    public function nombreEstado(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    /** Estado para el componente <x-estado> (colores). */
    public function estadoBadge(): string
    {
        return match ($this->estado) {
            'autorizado' => 'registrado',
            'iniciado' => 'pendiente',
            'anulado' => 'anulado',
            default => 'rechazado',
        };
    }

    public function nombreTipoPago(): string
    {
        return config("funeraria.webpay.tipos_pago.{$this->tipo_pago}", $this->tipo_pago ?? '—');
    }

    /** Pagado en Webpay pero sin abono (por ejemplo, el saldo cambió mientras pagaba): requiere revisión. */
    public function requiereRevision(): bool
    {
        return $this->estado === 'autorizado' && ! $this->abono_id;
    }
}
