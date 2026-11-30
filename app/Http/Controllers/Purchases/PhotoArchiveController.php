<?php

namespace App\Http\Controllers\Purchases;

use App\Actions\Purchases\DownloadPhotoArchive;
use App\Actions\Purchases\RequestPhotoArchive;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\PhotoArchive;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * «Descargar todas» en «Mis compras» (docs/ESPECIFICACION.md §4.3, tarea
 * 2.11): pide el ZIP con las fotos del evento y lo entrega cuando está listo.
 */
class PhotoArchiveController extends Controller
{
    public function store(Request $request, Event $event, RequestPhotoArchive $archives): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $archives->handle($user, $event);

        return back();
    }

    public function download(Request $request, PhotoArchive $archive, DownloadPhotoArchive $download): RedirectResponse
    {
        Gate::authorize('download', $archive);

        /** @var User $user */
        $user = $request->user();

        return redirect()->away($download->handle($archive, $user));
    }
}
