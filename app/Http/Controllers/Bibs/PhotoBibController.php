<?php

namespace App\Http\Controllers\Bibs;

use App\Actions\Bibs\AddPhotoBib;
use App\Actions\Bibs\ConfirmBibDetection;
use App\Actions\Bibs\MarkPhotoWithoutBib;
use App\Actions\Bibs\RejectBibDetection;
use App\Actions\Bibs\ReopenPhotoBibReview;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bibs\AddPhotoBibRequest;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Identificación de dorsales de una foto (docs/ESPECIFICACION.md §5, tarea
 * 1.11). Lo usan el organizador (routes/organizer.php) y el admin
 * (routes/admin.php); EventPolicy::identifyBibs() decide quién. Cada
 * acción vuelve a la misma página, con su apartado y su página.
 */
class PhotoBibController extends Controller
{
    public function confirm(Request $request, Event $event, Photo $photo, BibDetection $bibDetection, ConfirmBibDetection $confirm): RedirectResponse
    {
        Gate::authorize('identifyBibs', $event);

        $detection = $confirm->handle($photo, $bibDetection, $this->reviewer($request));

        return $this->back(__('Bib :bib confirmed.', ['bib' => $detection->bib_number]));
    }

    public function reject(Request $request, Event $event, Photo $photo, BibDetection $bibDetection, RejectBibDetection $reject): RedirectResponse
    {
        Gate::authorize('identifyBibs', $event);

        $detection = $reject->handle($photo, $bibDetection, $this->reviewer($request));

        return $this->back(__('Bib :bib discarded.', ['bib' => $detection->bib_number]));
    }

    public function store(AddPhotoBibRequest $request, Event $event, Photo $photo, AddPhotoBib $add): RedirectResponse
    {
        $replaces = $request->validated('replaces') !== null
            ? $photo->bibDetections()->whereKey($request->integer('replaces'))->firstOrFail()
            : null;

        $detection = $add->handle($photo, $request->bibNumber(), $this->reviewer($request), $replaces);

        return $this->back($replaces !== null
            ? __('Bib corrected to :bib.', ['bib' => $detection->bib_number])
            : __('Bib :bib added.', ['bib' => $detection->bib_number]));
    }

    public function markWithoutBib(Request $request, Event $event, Photo $photo, MarkPhotoWithoutBib $mark): RedirectResponse
    {
        Gate::authorize('identifyBibs', $event);

        $mark->handle($photo, $this->reviewer($request));

        return $this->back(__('Photo marked without a visible bib.'));
    }

    public function reopen(Event $event, Photo $photo, ReopenPhotoBibReview $reopen): RedirectResponse
    {
        Gate::authorize('identifyBibs', $event);

        $reopen->handle($photo);

        return $this->back(__('The photo is pending again.'));
    }

    private function reviewer(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function back(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
