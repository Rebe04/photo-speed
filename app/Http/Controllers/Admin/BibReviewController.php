<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Bibs\GetBibReview;
use App\Actions\Bibs\GetBibReviewEvents;
use App\Enums\BibReviewFilter;
use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Identificación de dorsales del admin, en cualquier evento (tarea 1.11):
 * primero los eventos con fotos pendientes, luego las fotos de cada uno. Los
 * cambios en cada foto los recibe Bibs\PhotoBibController.
 */
class BibReviewController extends Controller
{
    public function index(GetBibReviewEvents $events): Response
    {
        return Inertia::render('admin/bibs/index', $events->handle());
    }

    public function show(Request $request, Event $event, GetBibReview $review): Response
    {
        Gate::authorize('identifyBibs', $event);

        return Inertia::render('admin/bibs/show', [
            ...$review->handle($event, BibReviewFilter::tryFrom($request->string('filter')->toString())),
            'organizer' => $event->organizer->organizerProfile->organization_name ?? $event->organizer->name,
        ]);
    }
}
