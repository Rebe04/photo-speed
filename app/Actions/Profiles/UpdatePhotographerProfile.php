<?php

namespace App\Actions\Profiles;

use App\Enums\DocumentType;
use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdatePhotographerProfile
{
    public function __construct(private readonly UpdateUserIdentity $updateIdentity) {}

    /**
     * @param  array{display_name: string, bio: string|null, instagram: string|null, city: string}  $profile
     * @param  array{phone: string, document_type: DocumentType|null, document_number: string|null}  $identity
     */
    public function handle(User $user, array $profile, array $identity): PhotographerProfile
    {
        return DB::transaction(function () use ($user, $profile, $identity): PhotographerProfile {
            $this->updateIdentity->handle($user, $identity);

            return $user->photographerProfile()->updateOrCreate([], $profile);
        });
    }
}
