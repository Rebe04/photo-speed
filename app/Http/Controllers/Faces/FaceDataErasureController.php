<?php

namespace App\Http\Controllers\Faces;

use App\Actions\Faces\EraseFaceData;
use App\Actions\Faces\RecordFaceConsent;
use App\Enums\FaceConsentPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Faces\EraseFaceDataRequest;
use App\Support\Selfie;
use Aws\Rekognition\Exception\RekognitionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Borrar mis datos» (docs/ESPECIFICACION.md §6, tarea 1.11d): página
 * pública, con cuenta o sin ella.
 *
 * La respuesta es siempre la misma, encuentre o no la cara: cualquiera puede
 * subir la foto de otra persona, y decir dónde la encontró revelaría a qué
 * carreras fue.
 */
class FaceDataErasureController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('public/face-data-erasure', [
            'termsUrl' => '/terminos',
        ]);
    }

    public function store(EraseFaceDataRequest $request, RecordFaceConsent $consent, EraseFaceData $erase): RedirectResponse
    {
        $consent->handle($request, FaceConsentPurpose::Erasure, $request->email());

        try {
            $erase->handle(Selfie::bytes($request->selfie()));
        } catch (RekognitionException $exception) {
            report($exception);

            throw ValidationException::withMessages(['selfie' => __('We could not finish deleting your data. Try again in a few minutes.')]);
        }

        Inertia::flash('faceDataErased', true);

        return to_route('face-data-erasure.show');
    }
}
