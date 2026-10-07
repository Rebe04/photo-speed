<?php

namespace App\Http\Controllers;

use App\Actions\Dashboard\GetPhotographerDashboard;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Cada rol ve su panel. Los fotógrafos ven sus ventas; el organizador,
     * sus eventos; el resto, un estado vacío que lleva a su siguiente paso.
     */
    public function __invoke(Request $request, GetPhotographerDashboard $photographerDashboard): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasRole(Role::Photographer)) {
            return Inertia::render('photographer/dashboard', $photographerDashboard->handle($user));
        }

        if ($user->hasRole(Role::Admin)) {
            return Inertia::render('dashboard', ['panel' => Role::Admin->value]);
        }

        if ($user->hasRole(Role::Organizer)) {
            return to_route('organizer.events.index');
        }

        return Inertia::render('dashboard', ['panel' => Role::Athlete->value]);
    }
}
