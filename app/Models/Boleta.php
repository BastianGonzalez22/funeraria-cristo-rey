<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Boleta electrónica de un pago (simulación del formato del SII: DTE 39 afecta o 41 exenta). */
class Boleta extends Model
{
    protected $table = 'boletas';

    public const TIPOS = [39 => 'Boleta electrónica', 41 => 'Boleta exenta electrónica'];

    public const ESTADOS = ['emitida' => 'Emitida', 'aceptada' => 'Aceptada por el SII', 'anulada' => 'Anulada'];

    protected $fillable = [
        'abono_id', 'tipo_dte', 'folio', 'fecha_emision', 'rut_receptor', 'nombre_receptor', 'detalle',
        'neto', 'iva', 'exento', 'total', 'estado', 'track_id', 'ambiente', 'xml', 'nota',
    ];

    protected function casts(): array
    {
        return [
            'fecha_emision' => 'datetime',
            'tipo_dte' => 'integer', 'folio' => 'integer',
            'neto' => 'integer', 'iva' => 'integer', 'exento' => 'integer', 'total' => 'integer',
        ];
    }

    public function abono(): BelongsTo
    {
        return $this->belongsTo(Abono::class);
    }

    public function nombreTipo(): string
    {
        return self::TIPOS[$this->tipo_dte] ?? 'DTE '.$this->tipo_dte;
    }

    public function nombreEstado(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    public function numero(): string
    {
        return str_pad((string) $this->folio, 6, '0', STR_PAD_LEFT);
    }
}
