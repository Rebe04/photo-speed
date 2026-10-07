<?php

namespace Database\Factories;

use App\Enums\PayoutMethod;
use App\Models\PayoutAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * El titular se copia del usuario, como en UpdatePayoutAccount.
 *
 * @extends Factory<PayoutAccount>
 */
class PayoutAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->withIdentity(),
            'method' => PayoutMethod::Nequi,
            'details' => fn (array $attributes) => [
                'phone' => '3'.fake()->numerify('#########'),
                ...$this->holder($attributes['user_id']),
            ],
        ];
    }

    public function bankTransfer(): static
    {
        return $this->state(fn (array $attributes) => [
            'method' => PayoutMethod::BankTransfer,
            'details' => fn (array $attributes) => [
                'bank' => 'bancolombia',
                'account_type' => 'savings',
                'account_number' => fake()->numerify('###########'),
                ...$this->holder($attributes['user_id']),
            ],
        ]);
    }

    /**
     * @return array{holder_name: string, holder_document_type: string, holder_document_number: string}
     */
    private function holder(int|User $user): array
    {
        $user = $user instanceof User ? $user : User::findOrFail($user);

        return [
            'holder_name' => $user->name,
            'holder_document_type' => $user->document_type->value ?? 'cc',
            'holder_document_number' => $user->document_number ?? '1020304050',
        ];
    }
}
