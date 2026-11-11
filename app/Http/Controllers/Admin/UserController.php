<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Users\GetUserDetail;
use App\Actions\Admin\Users\GetUsers;
use App\Actions\Admin\Users\SetUserDisabled;
use App\Actions\Admin\Users\SupportUser;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Usuarios en el admin (tarea 1.25): la lista con búsqueda y filtros, la
 * ficha de cada cuenta y las acciones de soporte. No se borran usuarios:
 * se deshabilitan.
 */
class UserController extends Controller
{
    public function index(Request $request, GetUsers $users): Response
    {
        Gate::authorize('viewAny', User::class);

        $role = $request->string('role')->toString();
        $status = $request->string('status')->toString();

        return Inertia::render('admin/users/index', $users->handle(
            trim($request->string('q')->limit(100, '')->toString()),
            in_array($role, GetUsers::ROLES, true) ? $role : null,
            in_array($status, GetUsers::STATUSES, true) ? $status : null,
        ));
    }

    public function show(Request $request, User $user, GetUserDetail $detail): Response
    {
        Gate::authorize('view', $user);

        return Inertia::render('admin/users/show', $detail->handle($user, $this->admin($request)));
    }

    public function sendPasswordReset(Request $request, User $user, SupportUser $support): RedirectResponse
    {
        Gate::authorize('support', $user);

        $sent = $support->sendPasswordResetLink($user, $this->admin($request));

        Inertia::flash('toast', $sent
            ? ['type' => 'success', 'message' => __('We sent :email a link to change the password.', ['email' => $user->email])]
            : ['type' => 'error', 'message' => __('A link was sent a moment ago. Wait a minute before sending another.')]);

        return to_route('admin.users.show', $user);
    }

    public function resendVerification(Request $request, User $user, SupportUser $support): RedirectResponse
    {
        Gate::authorize('support', $user);

        $support->resendEmailVerification($user, $this->admin($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('We sent the verification email again.')]);

        return to_route('admin.users.show', $user);
    }

    public function resetTwoFactor(Request $request, User $user, SupportUser $support): RedirectResponse
    {
        Gate::authorize('support', $user);

        $support->resetTwoFactor($user, $this->admin($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Two-factor authentication is off for this account.')]);

        return to_route('admin.users.show', $user);
    }

    public function disable(Request $request, User $user, SetUserDisabled $setDisabled): RedirectResponse
    {
        Gate::authorize('disable', $user);

        $validated = $request->validate(
            ['reason' => ['required', 'string', 'max:255']],
            attributes: ['reason' => __('reason')],
        );

        $setDisabled->disable($user, $this->admin($request), trim($validated['reason']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The account was disabled.')]);

        return to_route('admin.users.show', $user);
    }

    public function enable(Request $request, User $user, SetUserDisabled $setDisabled): RedirectResponse
    {
        Gate::authorize('disable', $user);

        $setDisabled->enable($user, $this->admin($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The account was enabled again.')]);

        return to_route('admin.users.show', $user);
    }

    private function admin(Request $request): User
    {
        /** @var User $admin */
        $admin = $request->user();

        return $admin;
    }
}
