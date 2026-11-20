<?php

namespace App\Http\Controllers\Organizer;

use App\Actions\Bibs\GetBibReview;
use App\Enums\BibReviewFilter;
use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Identificación de dorsales en un evento del organizador (tarea 1.11). Los
 * cambios en cada foto los recibe Bibs\PhotoBibController.
 */
class EventBibController extends Controller
{
    public function index(Request $request, Event $event, GetBibReview $review): Response
    {
        Gate::authorize('identifyBibs', $event);

        return Inertia::render('organizer/events/bibs', [
            ...$review->handle($event, BibReviewFilter::tryFrom($request->string('filter')->toString())),
            'rulesMissing' => $event->rules === null,
            // Patrocinado: sin la pestaña de cupones (§3.6, 1.28).
            'sponsored' => $event->sponsored,
        ]);
    }
}
