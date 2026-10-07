<?php

use App\Enums\PayoutMethod;
use App\Enums\Role;
use App\Models\PayoutAccount;
use App\Models\User;
use App\Notifications\PayoutAccountUpdated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Notification::fake());

function payee(Role $role = Role::Photographer): User
{
    return User::factory()->withIdentity()->create([
        'name' => 'Ana Foto',
        'document_number' => '1020304050',
    ])->assignRole(Role::Athlete, $role);
}

/**
 * @return array<string, string>
 */
function bankForm(array $overrides = []): array
{
    return [
        'method' => 'bank_transfer',
        'bank' => 'bancolombia',
        'bank_account_type' => 'savings',
        'account_number' => '045-1234-5678',
        ...$overrides,
    ];
}

test('the payout page asks for the password first', function () {
    $this->actingAs(payee())
        ->get(route('payout-account.edit'))
        ->assertRedirect(route('password.confirm'));
});

test('only photographers and organizers have a payout account', function () {
    $athlete = User::factory()->withIdentity()->create()->assignRole(Role::Athlete);

    $this->actingAs($athlete)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('payout-account.edit'))
        ->assertForbidden();

    $this->actingAs($athlete)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('payout-account.update'), bankForm())
        ->assertForbidden();
});

test('a photographer registers a bank account, stored encrypted', function () {
    $user = payee();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('payout-account.update'), bankForm())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('payout-account.edit'));

    $account = $user->fresh()->payoutAccount;

    expect($account->method)->toBe(PayoutMethod::BankTransfer)
        ->and($account->details)->toBe([
            'bank' => 'bancolombia',
            'account_type' => 'savings',
            'account_number' => '04512345678',
            'holder_name' => 'Ana Foto',
            'holder_document_type' => 'cc',
            'holder_document_number' => '1020304050',
        ]);

    $raw = DB::table('payout_accounts')->where('id', $account->id)->value('details');

    expect($raw)->not->toContain('04512345678')
        ->and($raw)->not->toContain('1020304050');
});

test('an approved organizer registers a nequi account', function () {
    $user = payee(Role::Organizer);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('payout-account.update'), ['method' => 'nequi', 'nequi_phone' => '+57 310 999 8877'])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->payoutAccount->details)->toMatchArray([
        'phone' => '3109998877',
        'holder_document_number' => '1020304050',
    ])->not->toHaveKey('account_number');
});

test('the holder is always the user, whatever the form sends', function () {
    $user = payee();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('payout-account.update'), bankForm([
            'holder_name' => 'Otra Persona',
            'holder_document_number' => '99999999',
        ]))
        ->assertSessionHasNoErrors();

    expect($user->fresh()->payoutAccount->details)->toMatchArray([
        'holder_name' => 'Ana Foto',
        'holder_document_number' => '1020304050',
    ]);
});

test('a payout account needs the identity document first', function () {
    $user = User::factory()->create()->assignRole(Role::Photographer);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('payout-account.update'), bankForm())
        ->assertSessionHasErrors(['method' => 'Antes de registrar la cuenta de pago, agrega tu documento de identidad.']);

    expect($user->fresh()->payoutAccount)->toBeNull();
});

test('replacing the account keeps one per user and emails the user', function () {
    $user = payee();
    PayoutAccount::factory()->for($user)->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('payout-account.update'), bankForm())
        ->assertSessionHasNoErrors();

    expect(PayoutAccount::where('user_id', $user->id)->count())->toBe(1);

    Notification::assertSentTo($user, PayoutAccountUpdated::class, function (PayoutAccountUpdated $notification) use ($user) {
        $mail = $notification->toMail($user);

        return $mail->subject === 'Cambiaron tus datos de pago'
            && in_array('Desde ahora tus ventas se liquidan en Bancolombia ••••5678.', $mail->introLines, true);
    });
});

test('the page only gets the account masked', function () {
    $user = payee();
    PayoutAccount::factory()->for($user)->bankTransfer()->create();
    $number = $user->payoutAccount->details['account_number'];

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('payout-account.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/payout-account')
            ->where('account.method', 'bank_transfer')
            ->where('account.bank', 'Bancolombia')
            ->where('account.accountType', 'savings')
            ->where('account.last4', substr($number, -4))
            ->where('account.holderDocument', 'CC ••••4050')
            ->where('holder.document', 'CC 1020304050')
            ->has('banks', count(config('photospeed.banks'))),
        )
        ->assertDontSee($number);
});

test('payout fields are validated for the chosen method', function (array $form, string $field, string $message) {
    $this->actingAs(payee())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('payout-account.update'), $form)
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'unknown bank' => [bankForm(['bank' => 'banco_inventado']), 'bank', 'El valor seleccionado en banco no es válido.'],
    'short account' => [bankForm(['account_number' => '123']), 'account_number', 'Escribe el número de cuenta, solo dígitos (entre 6 y 20).'],
    'nequi without phone' => [['method' => 'nequi'], 'nequi_phone', 'El campo celular de Nequi es obligatorio.'],
    'nequi landline' => [['method' => 'nequi', 'nequi_phone' => '6044441234'], 'nequi_phone', 'Escribe el celular de Nequi, de 10 dígitos, por ejemplo 300 123 4567.'],
    'unknown method' => [['method' => 'paypal'], 'method', 'El valor seleccionado en método de pago no es válido.'],
]);
