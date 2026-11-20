<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\LoginWithLink;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginLinkRequest;
use App\Jobs\SendLoginLinkJob;
use App\Support\InAppBrowser;
use App\Support\LoginLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Entrar sin contraseña (docs/ESPECIFICACION.md §4.3, tarea 1.16): se pide
 * un enlace al correo y el enlace inicia sesión. Abrirlo solo muestra un
 * botón y es el botón el que entra: así no lo gastan los antivirus del
 * correo, que abren los enlaces para revisarlos.
 */
class LoginLinkController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login-link', [
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(LoginLinkRequest $request): RedirectResponse
    {
        SendLoginLinkJob::dispatch($request->string('email')->toString());

        // Lo mismo exista o no la cuenta.
        return back()->with('status', __('If there is an account with that email, we sent it a link to sign in.'));
    }

    public function show(Request $request): Response|RedirectResponse
    {
        ['state' => $state, 'user' => $user] = LoginLink::inspect($request);

        // Para saber, si alguien no pudo entrar, si llegó a abrirlo (1.29).
        Log::info('Login link opened.', [
            'user_id' => $user?->id,
            'state' => $state,
            'in_app' => InAppBrowser::app($request->userAgent()),
        ]);

        if ($state === 'ready' && $user !== null && $request->user()?->is($user)) {
            return redirect(LoginLink::destination($request));
        }

        return Inertia::render('auth/login-link-confirm', [
            'state' => $state,
            'email' => $state === 'ready' ? $user?->email : null,
            'action' => LoginLink::url($request),
        ]);
    }

    public function login(Request $request, LoginWithLink $login): RedirectResponse
    {
        ['state' => $state, 'user' => $user] = LoginLink::inspect($request);

        $signedIn = $state === 'ready' && $user !== null && $login->handle($request, $user);

        Log::info('Login link used.', [
            'user_id' => $user?->id,
            'state' => $state,
            'signed_in' => $signedIn,
            'in_app' => InAppBrowser::app($request->userAgent()),
        ]);

        if (! $signedIn) {
            return redirect(LoginLink::url($request));
        }

        return $user->hasEnabledTwoFactorAuthentication()
            ? to_route('two-factor.login')
            : redirect()->intended(LoginLink::destination($request));
    }
}
