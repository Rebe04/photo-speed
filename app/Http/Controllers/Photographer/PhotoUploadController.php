<?php

namespace App\Http\Controllers\Photographer;

use App\Actions\Photos\ConfirmPhotoUpload;
use App\Actions\Photos\CreatePhotoUploads;
use App\Http\Controllers\Controller;
use App\Http\Requests\Photographer\ConfirmPhotoRequest;
use App\Http\Requests\Photographer\PhotoUploadsRequest;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Subida de fotos: el navegador pide URLs prefirmadas por lotes, sube cada
 * archivo directo al disco de medios y lo confirma. El servidor nunca
 * recibe las fotos. Lo usa el subidor (tarea 1.8).
 */
class PhotoUploadController extends Controller
{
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
