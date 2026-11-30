<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mejoras solicitadas en la revisión del profesor (el registro de donaciones
 * se descartó: ver 2026_11_27_000002):
 *  - Pagos en línea con Webpay Plus (Transbank).
 *  - Mostrar velatorios en la página de inicio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos_webpay', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contrato_id')->constrained('contratos')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('abono_id')->nullable()->constrained('abonos')->nullOnDelete();
            $table->string('orden_compra', 26)->unique();
            $table->string('sesion', 61);
            $table->unsignedBigInteger('monto');
            $table->string('token', 64)->nullable()->unique();
            $table->string('ambiente', 12);                          // integracion | produccion
            $table->enum('estado', ['iniciado', 'autorizado', 'rechazado', 'anulado', 'error'])->default('iniciado');
            $table->string('codigo_autorizacion', 10)->nullable();
            $table->string('tarjeta', 4)->nullable();               // últimos 4 dígitos
            $table->string('tipo_pago', 4)->nullable();             // VD, VN, VC, SI, S2, NC, VP
            $table->unsignedSmallInteger('cuotas')->nullable();
            $table->smallInteger('codigo_respuesta')->nullable();
            $table->dateTime('fecha_transaccion')->nullable();
            $table->string('nota', 255)->nullable();
            $table->json('respuesta')->nullable();
            $table->timestamps();
            $table->index(['contrato_id', 'estado']);
        });

        Schema::table('solicitudes', function (Blueprint $table) {
            $table->boolean('mostrar_en_inicio')->default(false)->after('publicar_servicio');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE abonos MODIFY medio_pago ENUM('efectivo','transferencia','tarjeta','cuota_afp','cuota_ips','convenio','webpay') NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE abonos MODIFY medio_pago ENUM('efectivo','transferencia','tarjeta','cuota_afp','cuota_ips','convenio') NOT NULL");
        }
        Schema::table('solicitudes', fn (Blueprint $table) => $table->dropColumn('mostrar_en_inicio'));
        Schema::dropIfExists('pagos_webpay');
    }
};
