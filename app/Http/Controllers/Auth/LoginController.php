<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    private const MAX_INTENTOS = 5;

    /** Minutos de bloqueo según el número de bloqueo; después del último, el bloqueo es permanente. */
    private const ESCALA_MINUTOS = [1 => 15, 2 => 60];

    public function mostrar()
    {
        return view('auth.login');
    }

    public function ingresar(Request $request)
    {
        $cred = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::with('rol')->where('email', $cred['email'])->first();

        if ($user && $user->estado === 'bloqueado') {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'La cuenta está bloqueada por intentos fallidos. El administrador debe desbloquearla.']);
        }
        if ($user && $user->estado === 'inactivo') {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'La cuenta está inactiva.']);
        }

        // Bloqueo temporal vigente: no se revisa la contraseña hasta que venza
        if ($user && $user->bloqueado_hasta) {
            if ($user->bloqueado_hasta->isFuture()) {
                return back()->withInput($request->only('email'))
                    ->withErrors(['email' => 'Cuenta bloqueada temporalmente por intentos fallidos. Intente nuevamente en '
                        .$this->minutosRestantes($user).'.']);
            }
            $user->forceFill(['bloqueado_hasta' => null, 'intentos_fallidos' => 0])->save();
        }

        if (! Auth::attempt($cred, $request->boolean('recordar'))) {
            if ($user) {
                $user->intentos_fallidos = $user->intentos_fallidos + 1;
                if ($user->intentos_fallidos >= self::MAX_INTENTOS) {
                    $mensaje = $this->bloquear($user);
                    $user->save();

                    return back()->withInput($request->only('email'))->withErrors(['email' => $mensaje]);
                }
                $user->save();
            }

            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'Correo o contraseña incorrectos.']);
        }

        $request->session()->regenerate();
        $u = $request->user();
        $u->forceFill(['intentos_fallidos' => 0, 'bloqueos' => 0, 'bloqueado_hasta' => null, 'ultimo_acceso_at' => now()])->save();
        AuditService::registrar('inicio_sesion', "Inicio de sesión de {$u->email}", $u);

        return redirect()->intended(route('home'));
    }

    /**
     * Aplica el bloqueo escalonado: 15 minutos, luego 1 hora y, al tercero, permanente.
     * Devuelve el mensaje para el usuario. Cada bloqueo queda en la auditoría.
     */
    private function bloquear(User $user): string
    {
        $user->bloqueos = $user->bloqueos + 1;
        $user->intentos_fallidos = 0;
        $minutos = self::ESCALA_MINUTOS[$user->bloqueos] ?? null;

        // El último administrador activo nunca queda bloqueado de forma permanente:
        // si no hay otro que pueda liberarlo, se le aplica el bloqueo máximo temporal (1 hora) cada vez.
        if ($minutos === null && $this->esUltimoAdministrador($user)) {
            $minutos = max(self::ESCALA_MINUTOS);
        }

        if ($minutos === null) {
            $user->estado = 'bloqueado';
            $user->bloqueado_hasta = null;
            AuditService::registrar('usuario_bloqueado', "Bloqueo permanente de {$user->email} tras {$user->bloqueos} bloqueos por intentos fallidos", $user);

            return 'La cuenta está bloqueada por intentos fallidos. El administrador debe desbloquearla.';
        }

        $user->bloqueado_hasta = now()->addMinutes($minutos);
        AuditService::registrar('usuario_bloqueado_temporal', "Bloqueo de {$user->email} por {$minutos} minutos (bloqueo n.º {$user->bloqueos})", $user,
            ['bloqueado_hasta' => $user->bloqueado_hasta->format('d/m/Y H:i')]);

        return 'Demasiados intentos fallidos. La cuenta quedó bloqueada por '.($minutos >= 60 ? intdiv($minutos, 60).' hora' : $minutos.' minutos').'.';
    }

    private function esUltimoAdministrador(User $user): bool
    {
        if (! $user->tieneRol('administrador')) {
            return false;
        }

        return ! User::whereKeyNot($user->id)
            ->where('estado', 'activo')
            ->whereHas('rol', fn ($q) => $q->where('nombre', 'administrador'))
            ->exists();
    }

    private function minutosRestantes(User $user): string
    {
        $min = max(1, (int) ceil(now()->diffInSeconds($user->bloqueado_hasta, true) / 60));

        return $min === 1 ? '1 minuto' : $min.' minutos';
    }

    public function salir(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
