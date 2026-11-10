<?php

use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Illuminate\Support\Facades\Notification;

test('a user can exist without a password', function () {
    $user = User::factory()->withoutPassword()->create();

    expect($user->fresh()->password)->toBeNull();
});

test('a user without a password cannot log in with a password', function (string $password) {
    $user = User::factory()->withoutPassword()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => $password,
    ]);

    $this->assertGuest();
})->with(['empty' => '', 'any' => 'password']);

test('a user without a password can set one through the password reset flow', function () {
    Notification::fake();

    $user = User::factory()->withoutPassword()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, QueuedResetPassword::class, function (QueuedResetPassword $notification) use ($user) {
        $this->post(route('password.update'), [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors();

        return true;
    });

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'new-password',
    ]);

    $this->assertAuthenticatedAs($user);
});
