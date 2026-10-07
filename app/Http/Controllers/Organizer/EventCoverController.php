<?php

namespace App\Http\Controllers\Organizer;

use App\Actions\Events\ConfirmCoverUpload;
use App\Actions\Events\CreateCoverUpload;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\ConfirmCoverRequest;
use App\Http\Requests\Organizer\CoverUploadRequest;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Portada del evento: el navegador pide una URL prefirmada, sube el archivo
 * directo al disco de medios y confirma. El servidor nunca recibe la imagen.
 */
class EventCoverController extends Controller
{
    public function uploadUrl(CoverUploadRequest $request, Event $event, CreateCoverUpload $createUpload): JsonResponse
    {
        return response()->json($createUpload->handle($event, $request->string('content_type')->toString()));
    }

    public function store(ConfirmCoverRequest $request, Event $event, ConfirmCoverUpload $confirmUpload): RedirectResponse
    {
        $confirmUpload->handle($event, $request->string('path')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('We are processing the cover. It will be ready in a moment.')]);

        return to_route('organizer.events.edit', $event);
    }
}
