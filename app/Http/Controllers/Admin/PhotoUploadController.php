<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Photos\ConfirmPhotoUpload;
use App\Actions\Photos\CreatePhotoUploads;
use App\Actions\Photos\GetAdminPhotoUploader;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmPhotoForRequest;
use App\Http\Requests\Admin\PhotoUploadsForRequest;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * El superadmin sube fotos a nombre de un fotógrafo aprobado del evento
 * (docs/ESPECIFICACION.md §4.2, tarea 1.38), para el caso raro de unas
 * fotos que el fotógrafo no subió. La misma subida directa del fotógrafo,
 * sin la ventana de subida. Quién lo hace lo revisa EventPolicy::uploadPhotosFor.
 */
class PhotoUploadController extends Controller
{
    public function create(Request $request, Event $event, GetAdminPhotoUploader $uploader): Response
    {
        Gate::authorize('uploadPhotosFor', [$event]);

        $photographer = $request->integer('photographer') ?: null;

        return Inertia::render('admin/events/upload', $uploader->handle($event, $photographer));
    }

    public function uploadUrls(PhotoUploadsForRequest $request, Event $event, User $photographer, CreatePhotoUploads $createUploads): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        return response()->json($createUploads->handle($event, $photographer, $request->photoFiles(), $admin));
    }

    public function store(ConfirmPhotoForRequest $request, Event $event, User $photographer, ConfirmPhotoUpload $confirmUpload): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        ['photo' => $photo, 'photosLeft' => $photosLeft] = $confirmUpload->handle(
            $event,
            $photographer,
            $request->string('path')->toString(),
            $request->string('name')->toString(),
            $admin,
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
