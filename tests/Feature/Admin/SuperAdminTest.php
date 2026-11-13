<?php

use App\Enums\OrganizerProfileStatus;
use App\Enums\Role;
use App\Models\OrganizerProfile;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * El superadmin (PHOTOSPEED_SUPER_ADMINS, docs/ESPECIFICACION.md §2.2):
 * aprueba lo suyo, maneja su propia liquidación y deshabilita a otros admins.
 */

beforeEach(function () {
    Notification::fake();
    config(['photospeed.super_admins' => ['boss@example.com', 'second@example.com']]);

    $this->super = User::factory()->withIdentity()->create(['email' => 'boss@example.com'])->assignRole(Role::Admin);
});

test('a super admin is an admin with a listed and verified email', function () {
    $upper = User::factory()->create(['email' => 'Second@Example.com'])->assignRole(Role::Admin);
    $notAdmin = User::factory()->create(['email' => 'second@example.org']);
    $unverified = User::factory()->unverified()->create(['email' => 'x@example.com'])->assignRole(Role::Admin);
    config(['photospeed.super_admins' => ['boss@example.com', 'second@example.com', 'x@example.com']]);

    expect($this->super->isSuperAdmin())->toBeTrue()
        ->and($upper->isSuperAdmin())->toBeTrue()
        ->and($notAdmin->isSuperAdmin())->toBeFalse()
        ->and($unverified->isSuperAdmin())->toBeFalse()
        ->and(User::factory()->create()->assignRole(Role::Admin)->isSuperAdmin())->toBeFalse();

    $this->super->removeRole(Role::Admin);
    expect($this->super->fresh()->isSuperAdmin())->toBeFalse();

    config(['photospeed.super_admins' => []]);
    expect($upper->isSuperAdmin())->toBeFalse();
});

test('the super admin sees and approves their own organizer request', function () {
    Log::spy();
    $profile = OrganizerProfile::factory()->for($this->super)->create();

    $this->actingAs($this->super)
        ->get(route('admin.verifications.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('organizers', 1)
            ->where('organizers.0.id', $profile->id));

    $this->actingAs($this->super)
        ->post(route('admin.organizers.approve', $profile))
        ->assertRedirect(route('admin.verifications.index'));

    expect($profile->fresh()->status)->toBe(OrganizerProfileStatus::Approved)
        ->and($this->super->fresh()->hasRole(Role::Organizer))->toBeTrue();

    Log::shouldHaveReceived('notice')->with('Super admin approved their own organizer request.', ['user_id' => $this->super->id]);
});

test('the super admin verifies their own photographer profile', function () {
    $this->super->assignRole(Role::Photographer);
    $profile = PhotographerProfile::factory()->for($this->super)->submitted()->create();
    PayoutAccount::factory()->for($this->super)->create();

    $this->actingAs($this->super)
        ->get(route('admin.verifications.index'))
        ->assertInertia(fn (Assert $page) => $page->has('photographers', 1));

    $this->actingAs($this->super)
        ->post(route('admin.photographers.verify', $profile))
        ->assertRedirect(route('admin.verifications.index'));

    expect($profile->fresh()->isVerified())->toBeTrue();
});

test('a plain admin still cannot approve their own request', function () {
    $admin = User::factory()->create()->assignRole(Role::Admin);
    $profile = OrganizerProfile::factory()->for($admin)->create();

    $this->actingAs($admin)->post(route('admin.organizers.approve', $profile))->assertForbidden();

    expect($profile->fresh()->isPending())->toBeTrue();
});

test('the super admin handles their own payout', function () {
    $admin = User::factory()->create()->assignRole(Role::Admin);
    $ownPayout = (new Payout)->forceFill(['beneficiary_id' => $this->super->id]);
    $adminPayout = (new Payout)->forceFill(['beneficiary_id' => $admin->id]);

    expect($this->super->can('create', [Payout::class, $this->super]))->toBeTrue()
        ->and($this->super->can('update', $ownPayout))->toBeTrue()
        ->and($this->super->can('delete', $ownPayout))->toBeTrue()
        ->and($admin->can('create', [Payout::class, $admin]))->toBeFalse()
        ->and($admin->can('update', $adminPayout))->toBeFalse();

    $this->actingAs($this->super)
        ->get(route('admin.finances.beneficiaries.show', $this->super))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', true));
});

test('the super admin disables other admins, but not themselves or another super admin', function () {
    $admin = User::factory()->create()->assignRole(Role::Admin);
    $otherSuper = User::factory()->create(['email' => 'second@example.com'])->assignRole(Role::Admin);

    $this->actingAs($this->super)
        ->get(route('admin.users.show', $admin))
        ->assertInertia(fn (Assert $page) => $page->where('can.disable', true));

    $this->actingAs($this->super)
        ->post(route('admin.users.disable', $admin), ['reason' => 'Ya no trabaja con nosotros.'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.users.show', $admin));

    expect($admin->fresh()->isDisabled())->toBeTrue();

    $this->actingAs($this->super)->post(route('admin.users.disable', $this->super), ['reason' => 'x'])->assertForbidden();
    $this->actingAs($this->super)->post(route('admin.users.disable', $otherSuper), ['reason' => 'x'])->assertForbidden();

    // Un admin normal sigue sin poder deshabilitar a otro admin.
    $plain = User::factory()->create()->assignRole(Role::Admin);
    $this->actingAs($plain)->post(route('admin.users.disable', $this->super), ['reason' => 'x'])->assertForbidden();

    expect($this->super->fresh()->isDisabled())->toBeFalse()
        ->and($otherSuper->fresh()->isDisabled())->toBeFalse();
});
