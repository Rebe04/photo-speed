<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\GetVerificationQueue;
use App\Http\Controllers\Controller;
use App\Models\OrganizerProfile;
use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class VerificationController extends Controller
{
    public function __invoke(Request $request, GetVerificationQueue $queue): Response
    {
        Gate::authorize('viewAny', OrganizerProfile::class);
        Gate::authorize('viewAny', PhotographerProfile::class);

        /** @var User $admin */
        $admin = $request->user();

        return Inertia::render('admin/verifications', $queue->handle($admin));
    }
}
