<?php

namespace App\Actions\Faces;

use App\Enums\FaceConsentPurpose;
use App\Models\Event;
use App\Models\FaceConsent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Deja el registro de un selfie en `face_consents` (docs/ESPECIFICACION.md
 * §6): los términos dicen que subirlo es aceptar su uso, con cuenta o sin
 * ella. Se guarda al recibirlo, antes de procesarlo.
 */
class RecordFaceConsent
{
    public function handle(Request $request, FaceConsentPurpose $purpose, ?string $email = null, ?Event $event = null): FaceConsent
    {
        /** @var User|null $user */
        $user = $request->user();

        return FaceConsent::query()->forceCreate([
            'user_id' => $user?->id,
            'email' => $email ?? $user?->email,
            'event_id' => $event?->id,
            'purpose' => $purpose,
            'consent_version' => (string) config('photospeed.terms_version'),
            'ip' => (string) $request->ip(),
            'user_agent' => $request->userAgent() !== null ? Str::limit($request->userAgent(), 509) : null,
            'consented_at' => now(),
        ]);
    }
}
