<?php

use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\Photo;
use App\Models\User;
use App\Support\Media;
use Illuminate\Support\Facades\Storage;

/**
 * Foto lista (ya pasó por DetectBibsJob) del fotógrafo de la inscripción.
 *
 * @param  array<string, mixed>  $attributes
 */
function bibPhoto(EventPhotographer $enrollment, array $attributes = []): Photo
{
    return Photo::factory()->uploadedBy($enrollment)->ready()->create($attributes);
}

function bibReviewer(Role $role): User
{
    return User::factory()->create()->assignRole(Role::Athlete, $role);
}

beforeEach(function () {
    Storage::fake(Media::diskName());

    $this->enrollment = EventPhotographer::factory()
        ->for(Event::factory()->published(['bib_min' => 1, 'bib_max' => 3000]))
        ->create();
    $this->event = $this->enrollment->event;
    $this->organizer = $this->event->organizer;
    $this->photo = bibPhoto($this->enrollment);
    $this->page = route('organizer.events.bibs.index', $this->event);
});

test('the organizer confirms a suggested bib', function () {
    $detection = BibDetection::factory()->for($this->photo)->suggested()->create(['bib_number' => '128']);

    $this->actingAs($this->organizer)
        ->from($this->page)
        ->post(route('organizer.events.bibs.confirm', [$this->event, $this->photo, $detection]))
        ->assertSessionHasNoErrors()
        ->assertRedirect($this->page);

    $detection->refresh();

    expect($detection->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($detection->source)->toBe(BibDetectionSource::Ocr)
        ->and($detection->confidence)->toBe(7100)
        ->and($detection->reviewed_by)->toBe($this->organizer->id)
        ->and($detection->reviewed_at)->not->toBeNull()
        ->and(Photo::query()->unidentified()->exists())->toBeFalse();
});

test('the organizer rejects a bib and the photo stays unidentified', function () {
    $detection = BibDetection::factory()->for($this->photo)->suggested()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.reject', [$this->event, $this->photo, $detection]))
        ->assertSessionHasNoErrors();

    expect($detection->fresh()->status)->toBe(BibDetectionStatus::Rejected)
        ->and($detection->fresh()->reviewed_by)->toBe($this->organizer->id)
        ->and(Photo::query()->unidentified()->pluck('id')->all())->toBe([$this->photo->id]);
});

test('a confirmed bib can be rejected too', function () {
    $detection = BibDetection::factory()->for($this->photo)->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.reject', [$this->event, $this->photo, $detection]))
        ->assertSessionHasNoErrors();

    expect($detection->fresh()->status)->toBe(BibDetectionStatus::Rejected);
});

test('a bib added by hand is normalized, confirmed and manual', function () {
    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => ' #0042 '])
        ->assertSessionHasNoErrors();

    $detection = $this->photo->bibDetections()->sole();

    expect($detection->bib_number)->toBe('42')
        ->and($detection->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($detection->source)->toBe(BibDetectionSource::Manual)
        ->and($detection->confidence)->toBeNull()
        ->and($detection->reviewed_by)->toBe($this->organizer->id);
});

test('a bib added by hand must be a number', function (string $text) {
    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => $text])
        ->assertSessionHasErrors('bib_number');

    expect($this->photo->bibDetections()->exists())->toBeFalse();
})->with(['', 'abc', '12a', '12 34', '12345678901']);

test('a bib added by hand must be in the range of the event', function () {
    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '3001'])
        ->assertSessionHasErrors(['bib_number' => 'Los dorsales de este evento van del 1 al 3000.']);

    expect($this->photo->bibDetections()->exists())->toBeFalse();
});

test('without a range any bib of up to ten digits is accepted', function () {
    $this->event->rules->update(['bib_min' => null, 'bib_max' => null]);

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '1234567890'])
        ->assertSessionHasNoErrors();

    expect($this->photo->bibDetections()->sole()->bib_number)->toBe('1234567890');
});

test('adding a number the OCR suggested or that was rejected reuses its row', function (string $state) {
    BibDetection::factory()->for($this->photo)->{$state}()->create(['bib_number' => '612']);

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '612'])
        ->assertSessionHasNoErrors();

    $detection = $this->photo->bibDetections()->sole();

    expect($detection->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($detection->source)->toBe(BibDetectionSource::Manual)
        ->and($detection->bbox)->not->toBeNull();
})->with(['suggested', 'rejected']);

test('a bib the photo already has is not added twice', function () {
    BibDetection::factory()->for($this->photo)->create(['bib_number' => '612']);

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '0612'])
        ->assertSessionHasErrors(['bib_number' => 'Esta foto ya tiene el dorsal 612.']);

    expect($this->photo->bibDetections()->count())->toBe(1);
});

test('correcting a reading rejects it and the new number keeps its box and its face', function () {
    $face = FaceDetection::factory()->for($this->photo)->create();
    $wrong = BibDetection::factory()->for($this->photo)->suggested()->create([
        'bib_number' => '128',
        'bbox' => ['left' => 0.3, 'top' => 0.5, 'width' => 0.1, 'height' => 0.05],
        'face_detection_id' => $face->id,
    ]);

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '123', 'replaces' => $wrong->id])
        ->assertSessionHasNoErrors();

    $right = $this->photo->bibDetections()->where('bib_number', '123')->sole();

    expect($wrong->fresh()->status)->toBe(BibDetectionStatus::Rejected)
        ->and($right->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($right->source)->toBe(BibDetectionSource::Manual)
        ->and($right->bbox)->toEqual(['left' => 0.3, 'top' => 0.5, 'width' => 0.1, 'height' => 0.05])
        ->and($right->face_detection_id)->toBe($face->id);
});

test('correcting a reading to its own number confirms it', function () {
    $detection = BibDetection::factory()->for($this->photo)->suggested()->create(['bib_number' => '128']);

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '128', 'replaces' => $detection->id])
        ->assertSessionHasNoErrors();

    expect($detection->fresh()->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($this->photo->bibDetections()->count())->toBe(1);
});

test('only a reading of the same photo can be corrected', function () {
    $other = BibDetection::factory()->for(bibPhoto($this->enrollment))->suggested()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '123', 'replaces' => $other->id])
        ->assertSessionHasErrors('replaces');

    expect($other->fresh()->status)->toBe(BibDetectionStatus::Suggested);
});

test('a photo without a visible bib leaves the pending ones and its suggestions are rejected', function () {
    $suggested = BibDetection::factory()->for($this->photo)->suggested()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.without-bib.store', [$this->event, $this->photo]))
        ->assertSessionHasNoErrors();

    $this->photo->refresh();

    expect($this->photo->bibs_reviewed_at)->not->toBeNull()
        ->and($this->photo->bibs_reviewed_by)->toBe($this->organizer->id)
        ->and($suggested->fresh()->status)->toBe(BibDetectionStatus::Rejected)
        ->and($suggested->fresh()->reviewed_by)->toBe($this->organizer->id)
        ->and(Photo::query()->pendingBibReview()->exists())->toBeFalse()
        // Para el competidor sigue sin identificar (§4.3).
        ->and(Photo::query()->unidentified()->exists())->toBeTrue();
});

test('a photo with a confirmed bib cannot be marked without a bib', function () {
    BibDetection::factory()->for($this->photo)->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.without-bib.store', [$this->event, $this->photo]))
        ->assertSessionHasErrors(['photo' => 'Esta foto ya tiene un dorsal confirmado.']);

    expect($this->photo->fresh()->bibs_reviewed_at)->toBeNull();
});

test('a photo marked without a bib can go back to the pending ones', function () {
    $this->photo->forceFill(['bibs_reviewed_at' => now(), 'bibs_reviewed_by' => $this->organizer->id])->save();

    $this->actingAs($this->organizer)
        ->delete(route('organizer.events.bibs.without-bib.destroy', [$this->event, $this->photo]))
        ->assertSessionHasNoErrors();

    expect($this->photo->fresh()->bibs_reviewed_at)->toBeNull()
        ->and(Photo::query()->pendingBibReview()->exists())->toBeTrue();
});

test('adding a bib to a photo marked without one clears the mark', function () {
    $this->photo->forceFill(['bibs_reviewed_at' => now(), 'bibs_reviewed_by' => $this->organizer->id])->save();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '77'])
        ->assertSessionHasNoErrors();

    expect($this->photo->fresh()->bibs_reviewed_at)->toBeNull()
        ->and($this->photo->fresh()->bibs_reviewed_by)->toBeNull();
});

test('bibs are only identified on ready photos', function (PhotoStatus $status) {
    $this->photo->forceFill(['status' => $status])->save();
    $detection = BibDetection::factory()->for($this->photo)->suggested()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.confirm', [$this->event, $this->photo, $detection]))
        ->assertSessionHasErrors(['photo' => 'Esta foto no está disponible para identificar dorsales.']);

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '77'])
        ->assertSessionHasErrors('photo');

    expect($detection->fresh()->status)->toBe(BibDetectionStatus::Suggested);
})->with([PhotoStatus::Processed, PhotoStatus::Hidden, PhotoStatus::Failed]);

test('the admin identifies bibs in any event', function () {
    $admin = bibReviewer(Role::Admin);
    $detection = BibDetection::factory()->for($this->photo)->suggested()->create();

    $this->actingAs($admin)
        ->post(route('admin.events.bibs.confirm', [$this->event, $this->photo, $detection]))
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '9'])
        ->assertSessionHasNoErrors();

    expect($detection->fresh()->reviewed_by)->toBe($admin->id)
        ->and($this->photo->bibDetections()->where('status', BibDetectionStatus::Confirmed)->count())->toBe(2);
});

test('other organizers cannot identify bibs in the event', function () {
    $other = bibReviewer(Role::Organizer);
    $detection = BibDetection::factory()->for($this->photo)->suggested()->create();

    $this->actingAs($other)
        ->post(route('organizer.events.bibs.confirm', [$this->event, $this->photo, $detection]))
        ->assertForbidden();

    $this->actingAs($other)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '9'])
        ->assertForbidden();

    $this->actingAs($other)
        ->post(route('organizer.events.bibs.without-bib.store', [$this->event, $this->photo]))
        ->assertForbidden();

    expect($detection->fresh()->status)->toBe(BibDetectionStatus::Suggested)
        ->and($this->photo->fresh()->bibs_reviewed_at)->toBeNull();
});

test('the photographer does not identify bibs, not even in their own photos', function () {
    $photographer = $this->enrollment->photographer;
    $detection = BibDetection::factory()->for($this->photo)->suggested()->create();

    $this->actingAs($photographer)
        ->post(route('organizer.events.bibs.confirm', [$this->event, $this->photo, $detection]))
        ->assertForbidden();

    $this->actingAs($photographer)
        ->post(route('admin.events.bibs.confirm', [$this->event, $this->photo, $detection]))
        ->assertForbidden();

    expect($detection->fresh()->status)->toBe(BibDetectionStatus::Suggested);
});

test('a photo of another event or a reading of another photo is not found', function () {
    $otherPhoto = Photo::factory()->ready()->create();
    $otherDetection = BibDetection::factory()->for(bibPhoto($this->enrollment))->suggested()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $otherPhoto]), ['bib_number' => '9'])
        ->assertNotFound();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.confirm', [$this->event, $this->photo, $otherDetection]))
        ->assertNotFound();

    expect($otherDetection->fresh()->status)->toBe(BibDetectionStatus::Suggested);
});

test('a photo can have several bibs, one per competitor in it', function () {
    BibDetection::factory()->for($this->photo)->create(['bib_number' => '617']);
    $friend = BibDetection::factory()->for($this->photo)->suggested()->create(['bib_number' => '575']);

    // Sigue pendiente por el amigo, aunque ya esté identificada.
    expect(Photo::query()->pendingBibReview()->pluck('id')->all())->toBe([$this->photo->id]);

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.confirm', [$this->event, $this->photo, $friend]))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '1534'])
        ->assertSessionHasNoErrors();

    expect($this->photo->bibDetections()->where('status', BibDetectionStatus::Confirmed)->orderBy('bib_number')->pluck('bib_number')->all())
        ->toBe(['1534', '575', '617'])
        ->and(Photo::query()->pendingBibReview()->exists())->toBeFalse();
});
