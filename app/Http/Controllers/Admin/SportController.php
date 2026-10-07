<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Sports\CreateSport;
use App\Actions\Sports\UpdateSport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SportRequest;
use App\Models\Sport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lista de deportes que los organizadores eligen al crear eventos.
 */
class SportController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Sport::class);

        return Inertia::render('admin/sports', [
            'sports' => Sport::query()
                ->withCount('events')
                ->orderBy('name')
                ->get()
                ->map(fn (Sport $sport): array => [
                    'id' => $sport->id,
                    'name' => $sport->name,
                    'isActive' => $sport->is_active,
                    'eventsCount' => (int) $sport->getAttribute('events_count'),
                ])
                ->values()
                ->all(),
        ]);
    }

    public function store(SportRequest $request, CreateSport $createSport): RedirectResponse
    {
        $createSport->handle($request->string('name')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sport added.')]);

        return to_route('admin.sports.index');
    }

    public function update(SportRequest $request, Sport $sport, UpdateSport $updateSport): RedirectResponse
    {
        $updateSport->handle($sport, [
            'name' => $request->string('name')->toString(),
            'is_active' => $request->boolean('is_active', $sport->is_active),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sport saved.')]);

        return to_route('admin.sports.index');
    }
}
