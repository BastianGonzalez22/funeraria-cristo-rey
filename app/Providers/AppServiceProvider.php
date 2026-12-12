<?php

namespace App\Providers;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Carbon::setLocale('es');
        setlocale(LC_TIME, 'es_CL.UTF-8', 'es_ES.UTF-8', 'es');

        Paginator::defaultView('partials.paginacion');
        Paginator::defaultSimpleView('partials.paginacion');

        // RBAC por módulos (capítulo 6 del informe): los permisos se administran por rol.
        Gate::define('finanzas', fn (User $u) => $u->puede('finanzas'));
        Gate::define('gestion', fn (User $u) => $u->puede('urnas'));
        Gate::define('administrar-usuarios', fn (User $u) => $u->puede('roles'));
        Gate::define('inventario', fn (User $u) => $u->puede('stock', 'urnas', 'reposicion'));
        Gate::before(fn (User $u, string $habilidad) => str_starts_with($habilidad, 'modulo.') ? $u->puede(substr($habilidad, 7)) : null);

        View::share('funeraria', config('funeraria'));

        // Correo de "¿Olvidó su contraseña?" en español
        ResetPassword::toMailUsing(fn (User $u, string $token) => (new MailMessage)
            ->subject('Recuperar contraseña · '.config('funeraria.nombre'))
            ->greeting('Hola, '.$u->nombre)
            ->line('Recibimos una solicitud para restablecer la contraseña de su cuenta.')
            ->action('Crear nueva contraseña', route('password.reset', ['token' => $token, 'email' => $u->email]))
            ->line('El enlace vence en 60 minutos y se puede usar una sola vez.')
            ->line('Si usted no lo solicitó, ignore este correo: su contraseña no cambiará.')
            ->salutation(config('funeraria.nombre')));
    }
}
