<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'rol' => \App\Http\Middleware\EnsureRol::class,
            'permiso' => \App\Http\Middleware\EnsurePermiso::class,
            'activo' => \App\Http\Middleware\EnsureUsuarioActivo::class,
        ]);
        // Arquitectura en 3 capas: el frontend (Nginx) reenvía las peticiones desde la red privada
        // de la VPC; se confía en sus cabeceras X-Forwarded-* para conocer la IP real del visitante.
        $middleware->trustProxies(at: ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16']);
        // Webpay vuelve a esta URL desde el sitio de Transbank (no trae el token CSRF del formulario)
        $middleware->validateCsrfTokens(except: ['webpay/retorno']);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
