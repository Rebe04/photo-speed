<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Photos\GetHiddenPhotos;
use App\Actions\Photos\HidePhoto;
use App\Actions\Photos\UnhidePhoto;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HidePhotoRequest;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fotos ocultas por un reclamo (docs/ESPECIFICACION.md §6, «Páginas
 * legales», tarea 1.19b): el admin busca la foto por su número, la oculta
 * con un motivo o la vuelve a mostrar.
 */
class HiddenPhotoController extends Controller
{
    public function index(Request $request, GetHiddenPhotos $photos): Response
    {
        Gate::authorize('hide', Photo::class);

        $number = $request->string('foto')->trim()->toString();

        return Inertia::render('admin/photos/hidden', $photos->handle(
            // Un número que no es de una foto no busca nada.
            preg_match('/^\d{1,18}$/', $number) === 1 ? (int) $number : null,
        ));
    }

    public function store(HidePhotoRequest $request, Photo $photo, HidePhoto $hide): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $hide->handle($photo, $request->reason(), $admin);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photo :number hidden.', ['number' => $photo->id])]);

        return back();
    }

    public function destroy(Photo $photo, UnhidePhoto $unhide): RedirectResponse
    {
        Gate::authorize('hide', Photo::class);

        $unhide->handle($photo);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photo :number is visible again.', ['number' => $photo->id])]);

        return back();
    }
}
