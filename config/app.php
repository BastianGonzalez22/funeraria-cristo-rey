<?php

/*
| Solo se sobrescriben las opciones propias del proyecto; el resto de la
| configuración de "app" la aporta Laravel con sus valores por defecto.
*/
return [

    // Hora de Chile para pagos, auditoría, reportes y velatorios.
    'timezone' => env('APP_TIMEZONE', 'America/Santiago'),

];
