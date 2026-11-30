<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Segunda ronda de mejoras (el módulo de donaciones/causas se descartó):
 *  - Salas de velatorio (mantenedor y reserva por servicio).
 *  - Tarjeta recordatorio para compartir (foto, nacimiento y frase del difunto).
 *  - Boleta electrónica (simulación del formato del SII).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salas_velatorio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->nullable()->constrained('sucursales')->nullOnDelete();
            $table->string('nombre', 80);
            $table->unsignedSmallInteger('capacidad')->default(40);
            $table->unsignedInteger('precio')->default(0);          // valor referencial por velatorio
            $table->string('equipamiento', 255)->nullable();
            $table->string('descripcion', 255)->nullable();
            $table->enum('estado', ['disponible', 'mantencion', 'inactiva'])->default('disponible');
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
        });

        Schema::table('solicitudes', function (Blueprint $table) {
            $table->foreignId('sala_id')->nullable()->after('lugar_velatorio')->constrained('salas_velatorio')->nullOnDelete();
            $table->dateTime('sala_desde')->nullable()->after('sala_id');
            $table->dateTime('sala_hasta')->nullable()->after('sala_desde');
            $table->date('fecha_nacimiento')->nullable()->after('nombre_fallecido');
            $table->string('foto_difunto_path')->nullable()->after('fecha_defuncion');
            $table->string('frase_recuerdo', 200)->nullable()->after('foto_difunto_path');
            $table->index(['sala_id', 'sala_desde']);
        });

        Schema::create('boletas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('abono_id')->unique()->constrained('abonos')->restrictOnDelete();
            $table->unsignedSmallInteger('tipo_dte');                // 39 boleta afecta · 41 boleta exenta
            $table->unsignedInteger('folio');
            $table->dateTime('fecha_emision');
            $table->string('rut_receptor', 15)->nullable();
            $table->string('nombre_receptor', 150);
            $table->string('detalle', 255);
            $table->unsignedBigInteger('neto')->default(0);
            $table->unsignedBigInteger('iva')->default(0);
            $table->unsignedBigInteger('exento')->default(0);
            $table->unsignedBigInteger('total');
            $table->enum('estado', ['emitida', 'aceptada', 'anulada'])->default('emitida');
            $table->string('track_id', 20)->nullable();
            $table->string('ambiente', 12)->default('simulado');
            $table->longText('xml')->nullable();
            $table->string('nota', 255)->nullable();
            $table->timestamps();
            $table->unique(['tipo_dte', 'folio']);
        });

        $ahora = now();
        DB::table('salas_velatorio')->insert([
            ['nombre' => 'Sala San José', 'capacidad' => 60, 'precio' => 0, 'equipamiento' => 'Cafetería, baño, estacionamiento', 'descripcion' => 'Sala principal', 'estado' => 'disponible', 'orden' => 1, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['nombre' => 'Sala Cristo Rey', 'capacidad' => 40, 'precio' => 0, 'equipamiento' => 'Cafetería, baño', 'descripcion' => null, 'estado' => 'disponible', 'orden' => 2, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['nombre' => 'Sala Familiar', 'capacidad' => 20, 'precio' => 0, 'equipamiento' => 'Baño', 'descripcion' => 'Para despedidas íntimas', 'estado' => 'disponible', 'orden' => 3, 'created_at' => $ahora, 'updated_at' => $ahora],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('boletas');
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sala_id');
            $table->dropColumn(['sala_desde', 'sala_hasta', 'fecha_nacimiento', 'foto_difunto_path', 'frase_recuerdo']);
        });
        Schema::dropIfExists('salas_velatorio');
    }
};
