<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Abono extends Model
{
    protected $table = 'abonos';

    protected $fillable = [
        'contrato_id', 'usuario_id', 'numero_comprobante', 'monto', 'medio_pago', 'fecha',
        'referencia', 'adjunto_path', 'estado', 'motivo_anulacion', 'confirmado_por', 'confirmado_at',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'monto' => 'integer',
            'confirmado_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Los abonos nunca se eliminan: se anulan (queda en auditoría).
        static::deleting(fn () => throw new \LogicException('Los abonos no se eliminan; deben anularse.'));

        // Boleta electrónica: se emite cuando el pago queda registrado y se anula si se anula el pago
        static::saved(function (Abono $abono) {
            if (! $abono->wasRecentlyCreated && ! $abono->wasChanged('estado')) {
                return;
            }
            if ($abono->estado === 'registrado') {
                app(\App\Services\BoletaService::class)->emitirPara($abono);
            } elseif ($abono->estado === 'anulado') {
                app(\App\Services\BoletaService::class)->anularPara($abono, $abono->motivo_anulacion);
            }
        });
    }

    public function boleta(): HasOne
    {
        return $this->hasOne(Boleta::class);
    }

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(Contrato::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id')->withTrashed();
    }

    public function confirmadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmado_por')->withTrashed();
    }

    public function esDeclaradoPorFamilia(): bool
    {
        return ! $this->esWebpay() && (bool) $this->usuario?->puede('portal') && ! $this->usuario?->puede('finanzas');
    }

    public function nombreMedio(): string
    {
        return config("funeraria.medios_pago_en_linea.{$this->medio_pago}") ?? etiqueta('medios_pago', $this->medio_pago);
    }

    public function esWebpay(): bool
    {
        return $this->medio_pago === 'webpay';
    }

    public function pagoWebpay(): HasOne
    {
        return $this->hasOne(PagoWebpay::class);
    }
}
