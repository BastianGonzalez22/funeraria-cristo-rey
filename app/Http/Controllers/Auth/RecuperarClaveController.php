<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as ReglaClave;

/**
 * "¿Olvidó su contraseña?": envía un enlace de un solo uso que vence en 60 minutos
 * (tabla password_reset_tokens, token guardado con hash). La respuesta es siempre la misma
 * exista o no el correo, para no revelar qué cuentas están registradas (OWASP ASVS V2.5).
 */
class RecuperarClaveController extends Controller
{
    public function solicitar()
    {
        return view('auth.recuperar');
    }

    public function enviar(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);

        $user = User::where('email', $request->email)->first();
        if ($user && $user->estado !== 'inactivo') {
            $estado = Password::sendResetLink(['email' => $user->email]);
            if ($estado === Password::RESET_LINK_SENT) {
                AuditService::registrar('recuperacion_solicitada', "Solicitud de recuperación de contraseña de {$user->email}", $user);
            }
        }

        // Mismo mensaje siempre: no revela si el correo existe
        return back()->with('ok', __('passwords.sent'));
    }

    public function formulario(Request $request, string $token)
    {
        return view('auth.restablecer', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function restablecer(Request $request)
    {
        $datos = $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', ReglaClave::min(8)->letters()->numbers()],
        ]);

        $estado = Password::reset($datos, function (User $user, string $clave) {
            // Demostró ser dueño del correo: se limpia el bloqueo temporal (el permanente lo sigue liberando un administrador)
            $user->forceFill([
                'password' => $clave,
                'remember_token' => Str::random(60),
                'intentos_fallidos' => 0,
                'bloqueado_hasta' => null,
                'bloqueos' => 0,
            ])->save();
            event(new PasswordReset($user));
            AuditService::registrar('clave_restablecida', "Contraseña restablecida por enlace de recuperación: {$user->email}", $user);
        });

        if ($estado !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __($estado)]);
        }

        return redirect()->route('login')->with('ok', __('passwords.reset'));
    }
}
