<?php

use App\Models\User;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Fortify\Features;

/*
 * Los correos de la cuenta salen por la cola: en producción, un SMTP
 * bloqueado dejó colgado el registro hasta el 504 de nginx (tarea 1.20).
 */

test('the account emails are queued versions of the ones from laravel', function (string $class, string $parent) {
    expect(is_subclass_of($class, ShouldQueue::class))->toBeTrue()
        ->and(is_subclass_of($class, $parent))->toBeTrue();
})->with([
    'verify email' => [QueuedVerifyEmail::class, VerifyEmail::class],
    'reset password' => [QueuedResetPassword::class, ResetPassword::class],
]);

test('registering queues the verification email instead of sending it in the request', function () {
    $this->skipUnlessFortifyHas(Features::registration());
    Queue::fake();

    $this->post(route('register.store'), [
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'account_type' => 'athlete',
        'terms' => '1',
    ])->assertSessionHasNoErrors();

    Queue::assertPushed(
        SendQueuedNotifications::class,
        fn (SendQueuedNotifications $job): bool => $job->notification instanceof QueuedVerifyEmail,
    );
});

test('registering sends the queued verification email', function () {
    $this->skipUnlessFortifyHas(Features::registration());
    Notification::fake();

    $this->post(route('register.store'), [
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'account_type' => 'athlete',
        'terms' => '1',
    ]);

    $user = User::where('email', 'ana@example.com')->firstOrFail();

    // El falso guarda cada aviso por su clase exacta: el de Laravel no sale.
    Notification::assertSentTo($user, QueuedVerifyEmail::class);
    Notification::assertNotSentTo($user, VerifyEmail::class);
});

test('asking for the password reset link queues the email', function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
    Queue::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Queue::assertPushed(
        SendQueuedNotifications::class,
        fn (SendQueuedNotifications $job): bool => $job->notification instanceof QueuedResetPassword,
    );
});

test('smtp gives up instead of hanging the worker', function () {
    expect(config('mail.mailers.smtp.timeout'))->toBeInt()->toBeGreaterThan(0);
});

test('the account emails keep the spanish texts', function () {
    $user = User::factory()->unverified()->create();

    $verify = (new QueuedVerifyEmail)->toMail($user);
    $reset = (new QueuedResetPassword('token'))->toMail($user);

    expect($verify->subject)->toBe('Verifica tu correo electrónico')
        ->and($verify->actionText)->toBe('Verificar correo electrónico')
        ->and($reset->subject)->toBe('Restablece tu contraseña')
        ->and($reset->actionText)->toBe('Restablecer contraseña');
});
