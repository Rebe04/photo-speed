<?php

namespace App\Http\Controllers\Photographer;

use App\Actions\Sales\GetPhotographerSoldPhotos;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Galería de las fotos vendidas del fotógrafo (1.17).
 */
class SoldPhotoController extends Controller
{
    public function index(Request $request, GetPhotographerSoldPhotos $photos): Response
    {
        /** @var User $user */
        $user = $request->user();
        $eventId = $request->integer('event');

        return Inertia::render('photographer/sales/photos', $photos->handle($user, $eventId > 0 ? $eventId : null));
    }
}
