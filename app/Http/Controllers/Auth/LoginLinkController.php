<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\LoginWithLink;
use App\Actions\Auth\SendLoginLink;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginLinkRequest;
use App\Models\User;
use App\Support\LoginLink;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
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

    public function store(LoginLinkRequest $request, SendLoginLink $send): RedirectResponse
    {
        $send->handle($request->string('email')->toString());

        // Lo mismo exista o no la cuenta.
        return back()->with('status', __('If there is an account with that email, we sent it a link to sign in.'));
    }

    public function show(Request $request, User $user): Response|RedirectResponse
    {
        $state = $this->state($request, $user);

        if ($state === 'ready' && $request->user()?->is($user)) {
            return redirect($this->destination($request));
        }

        return Inertia::render('auth/login-link-confirm', [
            'state' => $state,
            'email' => $state === 'ready' ? $user->email : null,
            'action' => $this->link($request),
        ]);
    }

    public function login(Request $request, User $user, LoginWithLink $login): RedirectResponse
    {
        if ($this->state($request, $user) !== 'ready'
            || ! $login->handle($user, $request->string('nonce')->toString(), $this->expiresAt($request), $this->destination($request))) {
            return redirect($this->link($request));
        }

        return $user->hasEnabledTwoFactorAuthentication()
            ? to_route('two-factor.login')
            : redirect()->intended($this->destination($request));
    }

    /**
     * @return 'ready'|'used'|'invalid'
     */
    private function state(Request $request, User $user): string
    {
        if (! URL::hasCorrectSignature($request) || ! URL::signatureHasNotExpired($request)
            || ! hash_equals(LoginLink::hash($user), $request->string('hash')->toString())
            || ! $request->filled('nonce')) {
            return 'invalid';
        }

        return LoginLink::isUsed($request->string('nonce')->toString()) ? 'used' : 'ready';
    }

    /**
     * El enlace tal como llegó: la firma se valida sobre la URL con sus
     * parámetros en ese orden.
     */
    private function link(Request $request): string
    {
        return $request->url().'?'.$request->server->getString('QUERY_STRING');
    }

    private function expiresAt(Request $request): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp($request->integer('expires'), config('app.timezone'));
    }

    private function destination(Request $request): string
    {
        $event = $request->string('evento')->toString();

        return $event !== '' ? route('purchases.show', $event) : route('purchases.index');
    }
}
