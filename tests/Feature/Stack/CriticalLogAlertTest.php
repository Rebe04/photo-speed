<?php

use App\Notifications\CriticalLogged;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/*
 * Los `critical` del log llegan por correo (tarea 1.20), como mucho uno igual
 * cada `alert_throttle_minutes`.
 */

beforeEach(function () {
    Notification::fake();
    config(['photospeed.alerts_email' => 'alertas@example.com']);
});

test('a critical message is mailed to the alerts address with its context', function () {
    Log::critical('A second payment was approved for the same order: refund it by hand.', ['order' => 12, 'payment' => 34]);

    Notification::assertSentOnDemand(CriticalLogged::class, function (CriticalLogged $notification, array $channels, AnonymousNotifiable $notifiable): bool {
        $mail = $notification->toMail($notifiable);

        return $notifiable->routes['mail'] === 'alertas@example.com'
            && $notification->context === ['order' => '12', 'payment' => '34']
            && in_array('order: 12', $mail->introLines, true)
            && str_contains($mail->subject, 'A second payment was approved');
    });
});

test('the same message is mailed once within the throttle window', function () {
    Log::critical('An order could not be withdrawn: check it by hand.', ['order' => 1]);
    Log::critical('An order could not be withdrawn: check it by hand.', ['order' => 2]);
    Log::critical('A package was settled without photos: check it by hand.', ['order_item' => 3]);

    Notification::assertSentOnDemandTimes(CriticalLogged::class, 2);

    $this->travel(config('photospeed.alert_throttle_minutes') + 1)->minutes();
    Log::critical('An order could not be withdrawn: check it by hand.', ['order' => 4]);

    Notification::assertSentOnDemandTimes(CriticalLogged::class, 3);
});

test('lower levels are not mailed', function () {
    Log::error('Something failed.');
    Log::warning('Something looks odd.');

    Notification::assertNothingSent();
});

test('nothing is mailed without an alerts address', function () {
    config(['photospeed.alerts_email' => null]);

    Log::critical('An order could not be withdrawn: check it by hand.');

    Notification::assertNothingSent();
});

test('the alert is queued even if the transaction that logged it rolls back', function () {
    expect(new CriticalLogged('critical', 'x', [], 'now'))->not->toBeInstanceOf(ShouldQueueAfterCommit::class);

    try {
        DB::transaction(function () {
            Log::critical('An order could not be withdrawn: check it by hand.');

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    Notification::assertSentOnDemandTimes(CriticalLogged::class, 1);
});

test('exceptions in the context are summarized', function () {
    Log::critical('Unexpected failure.', ['exception' => new RuntimeException('Spaces timed out'), 'flags' => ['a' => true]]);

    Notification::assertSentOnDemand(CriticalLogged::class, fn (CriticalLogged $notification): bool => $notification->context === [
        'exception' => 'RuntimeException: Spaces timed out',
        'flags' => '{"a":true}',
    ]);
});

test('an alert that could not be queued does not use up the throttle', function () {
    // Sin el fake, el aviso va a una cola que no existe y falla.
    Notification::swap(new ChannelManager(app()));
    config(['queue.default' => 'missing']);

    Log::critical('An order could not be withdrawn: check it by hand.');

    Notification::fake();
    Log::critical('An order could not be withdrawn: check it by hand.');

    Notification::assertSentOnDemandTimes(CriticalLogged::class, 1);
});
