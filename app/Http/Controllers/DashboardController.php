<?php

namespace App\Http\Controllers;

use App\Actions\Dashboard\GetPhotographerDashboard;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Cada rol ve su panel. Los fotógrafos ven sus ventas; el resto, un
     * estado vacío que lleva a su siguiente paso.
     */
    public function __invoke(Request $request, GetPhotographerDashboard $photographerDashboard): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasRole(Role::Photographer)) {
            return Inertia::render('photographer/dashboard', $photographerDashboard->handle($user));
        }

        return Inertia::render('dashboard', [
            'panel' => match (true) {
                $user->hasRole(Role::Admin) => Role::Admin->value,
                $user->hasRole(Role::Organizer) => Role::Organizer->value,
                default => Role::Athlete->value,
            },
        ]);
    }
}
