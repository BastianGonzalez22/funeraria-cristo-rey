<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bloqueo temporal escalonado del inicio de sesión:
 * 1.er bloqueo 15 minutos, 2.º 1 hora, 3.º permanente (lo libera un administrador).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->timestamp('bloqueado_hasta')->nullable()->after('intentos_fallidos');
            $table->unsignedTinyInteger('bloqueos')->default(0)->after('bloqueado_hasta');
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn(['bloqueado_hasta', 'bloqueos']);
        });
    }
};
