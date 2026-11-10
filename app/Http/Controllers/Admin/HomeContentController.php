<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Home\ConfirmHomeImageUpload;
use App\Actions\Home\CreateHomeImageUpload;
use App\Actions\Home\CropHomeImage;
use App\Actions\Home\DeleteHomeImage;
use App\Actions\Home\GetHomeContentEditor;
use App\Actions\Home\MoveHomeImage;
use App\Actions\Home\UpdateHomeImage;
use App\Enums\HomeSection;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmHomeImageRequest;
use App\Http\Requests\Admin\CropHomeImageRequest;
use App\Http\Requests\Admin\HomeImageUploadRequest;
use App\Http\Requests\Admin\UpdateHomeImageRequest;
use App\Models\HomeImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gestor de contenidos del inicio (1.24): las fotos del hero, «Así de
 * rápido» e «Instantes». Las fotos se suben como las portadas: URL
 * prefirmada, subida directa al disco de medios y confirmación.
 */
class HomeContentController extends Controller
{
    public function edit(GetHomeContentEditor $editor): Response
    {
        Gate::authorize('viewAny', HomeImage::class);

        return Inertia::render('admin/home-content', $editor->handle());
    }

    public function uploadUrl(HomeImageUploadRequest $request, CreateHomeImageUpload $createUpload): JsonResponse
    {
        return response()->json($createUpload->handle($request->string('content_type')->toString()));
    }

    public function store(ConfirmHomeImageRequest $request, ConfirmHomeImageUpload $confirmUpload): RedirectResponse
    {
        $confirmUpload->handle($request->section(), $request->string('path')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('We are processing the photo. It will be ready in a moment.')]);

        return to_route('admin.home-content.edit');
    }

    public function update(UpdateHomeImageRequest $request, HomeImage $homeImage, UpdateHomeImage $updateImage): RedirectResponse
    {
        $updateImage->handle($homeImage, $request->values());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photo details saved.')]);

        return to_route('admin.home-content.edit');
    }

    public function crop(CropHomeImageRequest $request, HomeImage $homeImage, CropHomeImage $cropImage): RedirectResponse
    {
        $cropImage->handle($homeImage, $request->crop());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('We are applying the crop. It will be ready in a moment.')]);

        return to_route('admin.home-content.edit');
    }

    public function move(Request $request, HomeImage $homeImage, MoveHomeImage $moveImage): RedirectResponse
    {
        Gate::authorize('update', $homeImage);

        abort_if($homeImage->section !== HomeSection::Moment, 404);

        $validated = $request->validate(['direction' => ['required', 'in:up,down']]);

        $moveImage->handle($homeImage, $validated['direction'] === 'up');

        return to_route('admin.home-content.edit');
    }

    public function destroy(HomeImage $homeImage, DeleteHomeImage $deleteImage): RedirectResponse
    {
        Gate::authorize('delete', $homeImage);

        $deleteImage->handle($homeImage);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photo removed from the home page.')]);

        return to_route('admin.home-content.edit');
    }
}
