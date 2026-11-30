<?php

use App\Enums\EnrollmentMode;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Jobs\IdentifyBibsByFaceJob;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\EventRule;
use App\Models\PlatformSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array<string, mixed>
 */
function rulesForm(array $overrides = []): array
{
    return [
        'photo_price' => '12000',
        'package_price' => '45000',
        'organizer_fee_bps' => '500',
        'enrollment_mode' => 'approval',
        'enrollment_deadline' => '2026-11-10',
        'max_photographers' => '8',
        'max_photos_per_photographer' => '1500',
        'upload_deadline' => '2026-11-18',
        'sales_end_at' => '2026-12-31',
        'bib_min' => '1',
        'bib_max' => '3000',
        'watermark_text' => '',
        'guidelines' => "Usa el chaleco de prensa.\r\nNo entres a la vía.",
        ...$overrides,
    ];
}

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 7));

    $this->organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
    $this->event = Event::factory()->for($this->organizer, 'organizer')->create(['event_date' => '2026-11-15']);
});

test('the organizer opens the empty rules form with the fees that apply', function () {
    $this->actingAs($this->organizer)
        ->get(route('organizer.events.rules.edit', $this->event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/rules')
            ->where('event.id', $this->event->id)
            ->where('event.eventDate', '2026-11-15')
            ->where('rules', null)
            ->where('fees', ['platformFeeBps' => 1500, 'maxOrganizerFeeBps' => 800, 'maxSharedDiscountBps' => 8500, 'platformFeeLocked' => false, 'minimumPrices' => ['photo' => 10000, 'package' => 30000]])
            ->where('watermarkDefault', config('app.name')));
});

test('saving the rules stores them with the platform fee copied from the global one', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organizer.events.rules.edit', $this->event));

    $rules = $this->event->fresh()->rules;

    expect($rules->photo_price)->toBe(12000)
        ->and($rules->package_price)->toBe(45000)
        ->and($rules->platform_fee_bps)->toBe(1500)
        ->and($rules->organizer_fee_bps)->toBe(500)
        ->and($rules->enrollment_mode)->toBe(EnrollmentMode::Approval)
        ->and($rules->max_photographers)->toBe(8)
        ->and($rules->max_photos_per_photographer)->toBe(1500)
        ->and($rules->bib_min)->toBe(1)
        ->and($rules->bib_max)->toBe(3000)
        ->and($rules->watermark_text)->toBeNull()
        ->and($rules->watermark())->toBe(config('app.name'))
        ->and($rules->guidelines)->toBe("Usa el chaleco de prensa.\nNo entres a la vía.");
});

test('changing the bib range asks for the identification by face again', function () {
    $this->actingAs($this->organizer)->put(route('organizer.events.rules.update', $this->event), rulesForm());
    Queue::fake();

    // Las mismas reglas: nada que volver a calcular.
    $this->put(route('organizer.events.rules.update', $this->event), rulesForm())->assertSessionHasNoErrors();
    Queue::assertNotPushed(IdentifyBibsByFaceJob::class);

    // Del 1 al 999: el «2026» del año en la camiseta ya no es un dorsal.
    $this->put(route('organizer.events.rules.update', $this->event), rulesForm(['bib_max' => '999']))->assertSessionHasNoErrors();
    Queue::assertPushed(IdentifyBibsByFaceJob::class, 1);
});

test('the first bib written with leading zeros sets the digits of the bibs', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm(['bib_min' => '0001', 'bib_max' => '3000']))
        ->assertSessionHasNoErrors();

    $rules = $this->event->fresh()->rules;

    expect($rules->bib_min)->toBe(1)
        ->and($rules->bib_max)->toBe(3000)
        ->and($rules->bib_digits)->toBe(4);

    // El formulario lo muestra como se escribió.
    $this->get(route('organizer.events.rules.edit', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('rules.bibMin', '0001')->where('rules.bibMax', 3000));
});

test('the zeros of the last bib do not set the digits', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm(['bib_min' => '1', 'bib_max' => '0999']))
        ->assertSessionHasNoErrors();

    $rules = $this->event->fresh()->rules;

    expect($rules->bib_max)->toBe(999)
        ->and($rules->bib_digits)->toBeNull();
});

test('without the first bib the range starts at 0, until it is written', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm(['bib_min' => '', 'bib_max' => '999']))
        ->assertSessionHasNoErrors();

    expect($this->event->fresh()->rules->only(['bib_min', 'bib_max', 'bib_digits']))
        ->toBe(['bib_min' => 0, 'bib_max' => 999, 'bib_digits' => null]);

    $this->put(route('organizer.events.rules.update', $this->event), rulesForm(['bib_min' => '001', 'bib_max' => '999']))
        ->assertSessionHasNoErrors();

    expect($this->event->fresh()->rules->only(['bib_min', 'bib_max', 'bib_digits']))
        ->toBe(['bib_min' => 1, 'bib_max' => 999, 'bib_digits' => 3]);
});

test('the message of a last bib too long speaks of the digits', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm(['bib_min' => '001', 'bib_max' => '1500']))
        ->assertSessionHasErrors(['bib_max' => 'Con 001 como primer dorsal, los dorsales tienen 3 cifras: el último puede ser hasta el 999.']);
});

test('writing the bibs with zeros asks for the identification by face again', function () {
    $this->actingAs($this->organizer)->put(route('organizer.events.rules.update', $this->event), rulesForm(['bib_min' => '1', 'bib_max' => '999']));
    Queue::fake();

    $this->put(route('organizer.events.rules.update', $this->event), rulesForm(['bib_min' => '001', 'bib_max' => '999']))->assertSessionHasNoErrors();

    Queue::assertPushed(IdentifyBibsByFaceJob::class, 1);
});

test('the deadlines cover the whole day in Colombia', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm())
        ->assertSessionHasNoErrors();

    $rules = $this->event->fresh()->rules;

    expect($rules->upload_deadline->format('Y-m-d H:i:s'))->toBe('2026-11-18 23:59:59')
        ->and($rules->upload_deadline->timezone->getName())->toBe('America/Bogota')
        ->and($rules->sales_end_at->format('Y-m-d H:i:s'))->toBe('2026-12-31 23:59:59')
        ->and($rules->enrollment_deadline->format('Y-m-d H:i:s'))->toBe('2026-11-10 23:59:59');

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.rules.edit', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rules.enrollmentDeadline', '2026-11-10')
            ->where('rules.uploadDeadline', '2026-11-18')
            ->where('rules.uploadDeadlineTime', null)
            ->where('rules.salesEndAt', '2026-12-31')
            ->where('rules.salesEndTime', null));
});

test('the upload and the end of sales can close at an exact time', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm([
            'upload_deadline_time' => '18:00',
            'sales_end_time' => '20:30',
        ]))
        ->assertSessionHasNoErrors();

    $event = $this->event->fresh();

    expect($event->rules->upload_deadline->toIso8601String())->toBe('2026-11-18T18:00:00-05:00')
        ->and($event->rules->sales_end_at->toIso8601String())->toBe('2026-12-31T20:30:00-05:00')
        ->and($event->uploadClosesAt()->toIso8601String())->toBe('2026-11-18T18:00:00-05:00');

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.rules.edit', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rules.uploadDeadline', '2026-11-18')
            ->where('rules.uploadDeadlineTime', '18:00')
            ->where('rules.salesEndAt', '2026-12-31')
            ->where('rules.salesEndTime', '20:30'));
});

test('uploads close at the exact time and sales end at theirs', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm([
            'upload_deadline_time' => '18:00',
            'sales_end_at' => '2026-11-18',
            'sales_end_time' => '20:30',
        ]))
        ->assertSessionHasNoErrors();

    $event = $this->event->fresh();
    $event->status = EventStatus::Selling;
    $at = fn (string $time) => CarbonImmutable::parse("2026-11-18 {$time}", 'America/Bogota');

    expect($event->acceptsUploadsAt($at('18:00:00')))->toBeTrue()
        ->and($event->acceptsUploadsAt($at('18:00:01')))->toBeFalse()
        ->and($event->salesEnded($at('20:30:00')))->toBeFalse()
        ->and($event->salesEnded($at('20:30:01')))->toBeTrue();
});

test('sales can end the same day the upload closes, after its time', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm([
            'upload_deadline_time' => '18:00',
            'sales_end_at' => '2026-11-18',
        ]))
        ->assertSessionHasNoErrors();

    expect($this->event->fresh()->rules->sales_end_at->format('Y-m-d H:i:s'))->toBe('2026-11-18 23:59:59');
});

test('exact times that do not fit are refused', function (array $overrides, string $field, string $message) {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm($overrides))
        ->assertSessionHasErrors([$field => $message]);

    expect($this->event->fresh()->rules)->toBeNull();
})->with([
    'upload closing when the event starts' => [['upload_deadline' => '2026-11-15', 'upload_deadline_time' => '06:00'], 'upload_deadline_time', 'La subida no puede cerrar antes de que empiece el evento.'],
    'upload closing before the event starts' => [['upload_deadline' => '2026-11-15', 'upload_deadline_time' => '05:00'], 'upload_deadline_time', 'La subida no puede cerrar antes de que empiece el evento.'],
    'sales ending before the upload time' => [['upload_deadline_time' => '18:00', 'sales_end_at' => '2026-11-18', 'sales_end_time' => '17:59'], 'sales_end_time', 'Las ventas no pueden terminar antes del cierre de la subida.'],
    'a time without the sales day' => [['sales_end_at' => '', 'sales_end_time' => '20:00'], 'sales_end_at', 'Elige el día del fin de ventas.'],
    'not a time' => [['upload_deadline_time' => '6pm'], 'upload_deadline_time', 'El campo hora de cierre de la subida debe coincidir con el formato H:i.'],
]);

test('the optional rules can stay empty', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm([
            'organizer_fee_bps' => '0',
            'max_photographers' => '',
            'max_photos_per_photographer' => '',
            'sales_end_at' => '',
            'enrollment_deadline' => '',
            'bib_min' => '',
            'bib_max' => '',
            'guidelines' => '   ',
        ]))
        ->assertSessionHasNoErrors();

    $rules = $this->event->fresh()->rules;

    expect($rules->organizer_fee_bps)->toBe(0)
        ->and($rules->max_photographers)->toBeNull()
        ->and($rules->max_photos_per_photographer)->toBeNull()
        ->and($rules->sales_end_at)->toBeNull()
        ->and($rules->enrollment_deadline)->toBeNull()
        ->and($this->event->fresh()->enrollmentClosesAt()->toDateTimeString())->toBe('2026-11-14 23:59:59')
        ->and($rules->bib_min)->toBeNull()
        ->and($rules->bib_max)->toBeNull()
        ->and($rules->guidelines)->toBeNull();
});

test('the organizer cannot set the platform fee', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm(['platform_fee_bps' => '0']))
        ->assertSessionHasNoErrors();

    expect($this->event->fresh()->rules->platform_fee_bps)->toBe(1500);
});

test('invalid rules are refused', function (array $overrides, string $field) {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm($overrides))
        ->assertSessionHasErrors($field);

    expect($this->event->fresh()->rules)->toBeNull();
})->with([
    'no photo price' => [['photo_price' => ''], 'photo_price'],
    'photo price too low' => [['photo_price' => '500'], 'photo_price'],
    'price with decimals' => [['photo_price' => '12000.5'], 'photo_price'],
    'package not above a photo' => [['package_price' => '12000'], 'package_price'],
    'organizer fee above the cap' => [['organizer_fee_bps' => '801'], 'organizer_fee_bps'],
    'negative organizer fee' => [['organizer_fee_bps' => '-1'], 'organizer_fee_bps'],
    'unknown enrollment mode' => [['enrollment_mode' => 'invite'], 'enrollment_mode'],
    'zero photographers' => [['max_photographers' => '0'], 'max_photographers'],
    'zero photos' => [['max_photos_per_photographer' => '0'], 'max_photos_per_photographer'],
    'no upload deadline' => [['upload_deadline' => ''], 'upload_deadline'],
    'upload deadline before the event' => [['upload_deadline' => '2026-11-14'], 'upload_deadline'],
    'sales ending before the deadline' => [['sales_end_at' => '2026-11-17'], 'sales_end_at'],
    'enrollment closing on the event day' => [['enrollment_deadline' => '2026-11-15'], 'enrollment_deadline'],
    'bad enrollment deadline' => [['enrollment_deadline' => '10/11/2026'], 'enrollment_deadline'],
    'only the first bib' => [['bib_max' => ''], 'bib_max'],
    'bib range reversed' => [['bib_min' => '500', 'bib_max' => '100'], 'bib_max'],
    'bib range reversed with zeros' => [['bib_min' => '0500', 'bib_max' => '100'], 'bib_max'],
    'bib with letters' => [['bib_min' => 'A1'], 'bib_min'],
    'negative bib' => [['bib_max' => '-3'], 'bib_max'],
    'last bib longer than the zero padded first one' => [['bib_min' => '0001', 'bib_max' => '12000'], 'bib_max'],
    'watermark too long' => [['watermark_text' => str_repeat('a', 41)], 'watermark_text'],
    'guidelines too long' => [['guidelines' => str_repeat('a', 5001)], 'guidelines'],
]);

test('the fee cap message speaks in percent', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm(['organizer_fee_bps' => '900']))
        ->assertSessionHasErrors(['organizer_fee_bps' => 'Tu comisión puede ser de máximo 8%.']);
});

test('the photographer limit cannot go below the approved photographers', function () {
    $this->event->forceFill(['status' => EventStatus::Published, 'published_at' => now()])->save();
    $this->actingAs($this->organizer)->put(route('organizer.events.rules.update', $this->event), rulesForm());
    EventPhotographer::factory()->for($this->event)->count(3)->create();
    EventPhotographer::factory()->for($this->event)->pending()->create();

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm(['max_photographers' => '2']))
        ->assertSessionHasErrors(['max_photographers' => 'Ya hay 3 fotógrafos aprobados. El cupo no puede ser menor.']);

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm(['max_photographers' => '3']))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.rules.edit', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('approvedPhotographers', 3));
});

test('the upload deadline can be the day of the event', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm(['upload_deadline' => '2026-11-15', 'sales_end_at' => '2026-11-15']))
        ->assertSessionHasNoErrors();
});

test('other organizers and other roles cannot see or change the rules', function (Closure $user) {
    $user = $user();

    $this->actingAs($user)->get(route('organizer.events.rules.edit', $this->event))->assertForbidden();
    $this->actingAs($user)->put(route('organizer.events.rules.update', $this->event), rulesForm())->assertForbidden();

    expect($this->event->fresh()->rules)->toBeNull();
})->with([
    'another organizer' => [fn () => User::factory()->create()->assignRole([Role::Athlete, Role::Organizer])],
    'an admin' => [fn () => User::factory()->create()->assignRole([Role::Athlete, Role::Admin])],
    'a photographer' => [fn () => User::factory()->create()->assignRole([Role::Athlete, Role::Photographer])],
]);

test('a draft follows the global platform fee until it is published', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm())
        ->assertSessionHasNoErrors();

    PlatformSetting::current()->update(['platform_fee_bps' => 2000]);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.rules.edit', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('fees.platformFeeBps', 2000));

    $this->event->update(['cover_credit' => 'Ana Foto']);
    $this->event->forceFill(['cover_path' => 'events/1/cover/abc'])->save();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.publish', $this->event))
        ->assertSessionHasNoErrors();

    expect($this->event->fresh()->status)->toBe(EventStatus::Published)
        ->and($this->event->fresh()->rules->platform_fee_bps)->toBe(2000);
});

test('once published, the platform fee no longer follows the global one', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->published()->create(['event_date' => '2026-11-15']);
    expect($event->rules->platform_fee_bps)->toBe(1500);

    PlatformSetting::current()->update(['platform_fee_bps' => 2000]);

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $event), rulesForm(['photo_price' => '15000']))
        ->assertSessionHasNoErrors();

    $rules = $event->fresh()->rules;

    expect($rules->photo_price)->toBe(15000)
        ->and($rules->platform_fee_bps)->toBe(1500);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.rules.edit', $event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('fees.platformFeeBps', 1500)
            ->where('fees.platformFeeLocked', true));
});

test('a published event keeps its organizer fee when the admin lowers the cap', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->published()->create(['event_date' => '2026-11-15']);
    $event->rules->update(['organizer_fee_bps' => 800]);

    PlatformSetting::current()->update(['max_organizer_fee_bps' => 500]);

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $event), rulesForm(['organizer_fee_bps' => '800']))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $event), rulesForm(['organizer_fee_bps' => '801']))
        ->assertSessionHasErrors('organizer_fee_bps');

    expect($event->fresh()->rules->organizer_fee_bps)->toBe(800);
});

test('a draft must respect the current cap', function () {
    EventRule::factory()->for($this->event)->create(['organizer_fee_bps' => 800]);

    PlatformSetting::current()->update(['max_organizer_fee_bps' => 500]);

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm(['organizer_fee_bps' => '800']))
        ->assertSessionHasErrors('organizer_fee_bps');
});

test('the edit page marks the rules as done once saved', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), rulesForm())
        ->assertSessionHasNoErrors();

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.edit', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('event.missingForPublication', ['cover', 'cover_credit']));
});

test('deleting a draft deletes its rules', function () {
    EventRule::factory()->for($this->event)->create();

    $this->actingAs($this->organizer)
        ->delete(route('organizer.events.destroy', $this->event))
        ->assertRedirect(route('organizer.events.index'));

    expect(EventRule::query()->count())->toBe(0);
});
