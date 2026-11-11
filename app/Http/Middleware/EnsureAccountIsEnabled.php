<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una cuenta deshabilitada por el admin (tarea 1.25) no puede usar la
 * plataforma: en cuanto llega una petición con su sesión, se cierra y
 * vuelve al login con el aviso. Cubre todas las formas de entrar
 * (contraseña, enlace al correo, llave de acceso y doble factor), porque
 * todas terminan en una sesión.
 */
class EnsureAccountIsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isDisabled()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => __('Your account is disabled. Write to support if you think this is a mistake.'),
            ]);
        }

        return $next($request);
    }
}
