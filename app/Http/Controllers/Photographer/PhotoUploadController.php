<?php

namespace App\Http\Controllers\Photographer;

use App\Actions\Photos\ConfirmPhotoUpload;
use App\Actions\Photos\CreatePhotoUploads;
use App\Actions\Photos\GetPhotoUploader;
use App\Http\Controllers\Controller;
use App\Http\Requests\Photographer\ConfirmPhotoRequest;
use App\Http\Requests\Photographer\PhotoUploadsRequest;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Subida de fotos: el navegador pide URLs prefirmadas por lotes, sube cada
 * archivo directo al disco de medios y lo confirma. El servidor nunca
 * recibe las fotos.
 */
class PhotoUploadController extends Controller
{
    /**
     * El subidor (tarea 1.8). Se abre también con la subida cerrada, para
     * decirle al fotógrafo cuándo abre o que ya cerró.
     */
    public function create(Request $request, Event $event, GetPhotoUploader $uploader): Response
    {
        Gate::authorize('uploadPhotos', $event);

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('photographer/events/upload', $uploader->handle($event, $user));
    }

    public function uploadUrls(PhotoUploadsRequest $request, Event $event, CreatePhotoUploads $createUploads): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($createUploads->handle($event, $user, $request->photoFiles()));
    }

    public function store(ConfirmPhotoRequest $request, Event $event, ConfirmPhotoUpload $confirmUpload): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        ['photo' => $photo, 'photosLeft' => $photosLeft] = $confirmUpload->handle(
            $event,
            $user,
            $request->string('path')->toString(),
            $request->string('name')->toString(),
        );

        return response()->json([
            'photo' => [
                'id' => $photo->id,
                'name' => $photo->original_name,
                'status' => $photo->status->value,
            ],
            'photosLeft' => $photosLeft,
        ], $photo->wasRecentlyCreated ? 201 : 200);
    }
}
