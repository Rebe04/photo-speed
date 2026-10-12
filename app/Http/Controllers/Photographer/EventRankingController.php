<?php

namespace App\Http\Controllers\Photographer;

use App\Actions\Sales\GetEventRanking;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ranking del evento por fotos vendidas, para sus fotógrafos (1.17).
 */
class EventRankingController extends Controller
{
    public function show(Request $request, Event $event, GetEventRanking $ranking): Response
    {
        Gate::authorize('viewRanking', $event);

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('photographer/events/ranking', $ranking->handle($event, $user));
    }
}
