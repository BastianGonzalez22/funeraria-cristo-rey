<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** El registro de donaciones se reemplazó por el registro de pagos recibidos en Reportes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('donaciones');
    }

    public function down(): void
    {
        //
    }
};
