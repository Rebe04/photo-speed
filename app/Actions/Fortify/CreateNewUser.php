<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\Role;
use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * Every user is an athlete; those who sign up as photographers also get
     * the photographer role. Organizers are never self-assigned. Signing up
     * accepts the current terms (and, for photographers, the terms for
     * photographers), and the user keeps which version (§2.1, task 1.19).
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'account_type' => ['required', Rule::enum(Role::class)->only(Role::selfAssignable())],
            'terms' => ['accepted'],
            // Protección contra bots (1.22).
            Turnstile::FIELD => [new Turnstile],
        ], [
            'terms.accepted' => __('Accept the terms to continue.'),
        ])->validate();

        $accountType = Role::from($input['account_type']);

        return DB::transaction(function () use ($input, $accountType): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            // Quien se registra como fotógrafo acepta también los términos para
            // fotógrafos: la casilla es la misma (§2.1).
            $user->forceFill([
                'terms_version' => (string) config('photospeed.terms_version'),
                'terms_accepted_at' => now(),
                ...($accountType === Role::Photographer ? [
                    'photographer_terms_version' => (string) config('photospeed.terms_version'),
                    'photographer_terms_accepted_at' => now(),
                ] : []),
            ])->save();

            $user->assignRole(array_unique([Role::Athlete, $accountType], SORT_REGULAR));

            return $user;
        });
    }
}
