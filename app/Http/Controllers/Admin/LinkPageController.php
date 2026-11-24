<?php

namespace App\Http\Controllers\Admin;

use App\Actions\LinkPage\GetLinkPageEditor;
use App\Actions\LinkPage\GetLinkPageStats;
use App\Actions\LinkPage\MoveLinkPageLink;
use App\Actions\LinkPage\SaveLinkPageLink;
use App\Actions\LinkPage\UpdateLinkPageSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LinkPageLinkRequest;
use App\Http\Requests\Admin\LinkPageSettingsRequest;
use App\Models\LinkPageLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Enlaces (docs/ESPECIFICACION.md §8, tarea 1.31), solo el
 * superadmin: la página de enlaces, sus enlaces y sus estadísticas.
 */
class LinkPageController extends Controller
{
    public function index(Request $request, GetLinkPageEditor $editor, GetLinkPageStats $stats): Response
    {
        Gate::authorize('viewAny', LinkPageLink::class);

        return Inertia::render('admin/links', [
            ...$editor->handle(),
            'stats' => $stats->handle($request->string('from')->toString() ?: null, $request->string('to')->toString() ?: null),
        ]);
    }

    public function updateSettings(LinkPageSettingsRequest $request, UpdateLinkPageSettings $update): RedirectResponse
    {
        $update->handle($request->integer('event_count'), $request->validated('tagline'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Link page saved.')]);

        return to_route('admin.links.index');
    }

    public function store(LinkPageLinkRequest $request, SaveLinkPageLink $save): RedirectResponse
    {
        $save->handle($request->link());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Link added.')]);

        return to_route('admin.links.index');
    }

    public function update(LinkPageLinkRequest $request, LinkPageLink $linkPageLink, SaveLinkPageLink $save): RedirectResponse
    {
        $save->handle($request->link(), $linkPageLink);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Link saved.')]);

        return to_route('admin.links.index');
    }

    public function move(Request $request, LinkPageLink $linkPageLink, MoveLinkPageLink $move): RedirectResponse
    {
        Gate::authorize('update', $linkPageLink);

        $validated = $request->validate(['direction' => ['required', 'in:up,down']]);

        $move->handle($linkPageLink, $validated['direction'] === 'up');

        return to_route('admin.links.index');
    }

    public function destroy(LinkPageLink $linkPageLink): RedirectResponse
    {
        Gate::authorize('delete', $linkPageLink);

        // Sus clics se quedan, con el título copiado (link_page_hits.label).
        $linkPageLink->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Link removed.')]);

        return to_route('admin.links.index');
    }
}
