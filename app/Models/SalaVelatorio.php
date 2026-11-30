<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sala de velatorio de la funeraria. Cada servicio puede reservar una sala por un rango horario. */
class SalaVelatorio extends Model
{
    protected $table = 'salas_velatorio';

    public const ESTADOS = [
        'disponible' => 'Disponible',
        'mantencion' => 'En mantención',
        'inactiva' => 'Inactiva',
    ];

    protected $fillable = ['sucursal_id', 'nombre', 'capacidad', 'precio', 'equipamiento', 'descripcion', 'estado', 'orden'];

    protected function casts(): array
    {
        return ['capacidad' => 'integer', 'precio' => 'integer', 'orden' => 'integer'];
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /** Reservas vigentes (servicios no rechazados). */
    public function reservas(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'sala_id')
            ->where('estado', '!=', 'rechazada')
            ->whereNotNull('sala_desde');
    }

    public function scopeUsables($q)
    {
        return $q->where('estado', '!=', 'inactiva')->orderBy('orden')->orderBy('nombre');
    }

    public function nombreEstado(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    /** Texto que se usa como "lugar del velatorio" en la solicitud y en la página pública. */
    public function lugarTexto(): string
    {
        $suc = $this->sucursal;

        return trim($this->nombre.', '.config('funeraria.nombre').($suc?->direccion ? ' ('.$suc->direccion.')' : ''));
    }

    /** Servicio que ocupa la sala en un momento dado. */
    public function ocupadaEn(\DateTimeInterface $momento): ?Solicitud
    {
        return $this->reservas()->where('sala_desde', '<=', $momento)->where('sala_hasta', '>', $momento)->first();
    }
}
