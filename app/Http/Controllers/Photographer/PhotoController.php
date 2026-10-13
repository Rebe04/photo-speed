<?php

namespace App\Http\Controllers\Photographer;

use App\Actions\Photos\GetPhotographerPhotos;
use App\Enums\PhotographerPhotoFilter;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Mis fotos»: las fotos que el fotógrafo subió a cada evento, solo para
 * verlas (tarea 1.17b).
 */
class PhotoController extends Controller
{
    public function index(Request $request, GetPhotographerPhotos $photos): Response
    {
        /** @var User $user */
        $user = $request->user();
        $eventId = $request->integer('event');
        $bib = $request->string('bib')->trim()->toString();

        return Inertia::render('photographer/photos/index', $photos->handle(
            $user,
            $eventId > 0 ? $eventId : null,
            PhotographerPhotoFilter::tryFrom($request->string('filter')->toString()),
            $bib !== '' ? $bib : null,
        ));
    }
}
