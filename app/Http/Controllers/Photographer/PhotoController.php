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
        // Solo textos: `?bib[]=` llega como arreglo y no es un dorsal.
        $filter = $request->query('filter');
        $bib = $request->query('bib');
        $bib = is_string($bib) ? trim($bib) : '';

        return Inertia::render('photographer/photos/index', $photos->handle(
            $user,
            $eventId > 0 ? $eventId : null,
            is_string($filter) ? PhotographerPhotoFilter::tryFrom($filter) : null,
            $bib !== '' ? $bib : null,
        ));
    }
}
