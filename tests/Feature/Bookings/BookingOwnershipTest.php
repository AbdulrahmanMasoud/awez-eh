<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\BookingEvent;
use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use Carbon\CarbonImmutable;

/*
 * Invariant 1: a booking is read and moved by its resident and its counterpart only. To anyone
 * else, signed in or not, it does not exist.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00:00', 'UTC'));
    $this->alice = User::factory()->withPhone()->create();
    $this->craftsman = Provider::factory()->published()->create();
    $this->visit = Booking::factory()->of($this->craftsman)->for($this->alice, 'resident')->create(['scheduled_at' => '2026-12-10 13:00:00', 'address_note' => 'عمارة 12 شقة 5']);
    $this->mallory = User::factory()->withPhone()->create();
});

it('hides a booking from everyone but its two parties', function (): void {
    $this->actingAs($this->alice, 'sanctum')->getJson("/api/v1/bookings/{$this->visit->id}")->assertOk()->assertJsonPath('data.role', 'resident');
    $this->actingAs($this->craftsman->user, 'sanctum')->getJson("/api/v1/bookings/{$this->visit->id}")->assertOk()->assertJsonPath('data.role', 'counterpart');

    $this->actingAs($this->mallory, 'sanctum')->getJson("/api/v1/bookings/{$this->visit->id}")->assertNotFound()->assertJsonPath('code', 'not_found');

    app('auth')->forgetGuards();
    $this->getJson("/api/v1/bookings/{$this->visit->id}")->assertUnauthorized();
});

it('lets nobody else move a booking or give it a new time', function (string $move): void {
    $this->actingAs($this->mallory, 'sanctum')->postJson("/api/v1/bookings/{$this->visit->id}/{$move}", ['scheduled_at' => '2026-12-11T15:00:00+02:00', 'reason' => 'مش فاضي'])->assertNotFound();

    expect($this->visit->refresh()->status)->toBe(BookingStatus::Requested)
        ->and($this->visit->scheduled_at->toIso8601ZuluString())->toBe('2026-12-10T13:00:00Z')
        ->and(BookingEvent::query()->count())->toBe(0);
})->with(['confirm', 'decline', 'cancel', 'on-the-way', 'start', 'complete', 'no-show', 'reschedule']);

it('lists each account its own bookings, on its own side', function (): void {
    $viewing = Booking::factory()->propertyViewing()->for($this->alice, 'resident')->inStatus(BookingStatus::Confirmed)->create();
    // Mallory's booking with the same craftsman, and Alice booked as a craftsman herself.
    $mallorys = Booking::factory()->of($this->craftsman)->for($this->mallory, 'resident')->create();
    $alices = Provider::factory()->for($this->alice)->published()->create();
    $incoming = Booking::factory()->of($alices)->for($this->mallory, 'resident')->create();

    $this->actingAs($this->alice, 'sanctum');
    $mine = $this->getJson('/api/v1/me/bookings')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.per_page', 20);
    // The latest first.
    expect($mine->json('data.*.id'))->toBe([$viewing->id, $this->visit->id])
        ->and($mine->json('data.*.role'))->toBe(['resident', 'resident']);

    $this->getJson('/api/v1/me/bookings?status=confirmed')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $viewing->id);
    $this->getJson('/api/v1/me/bookings?status=completed')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/me/bookings?status=sideways')->assertUnprocessable();
    $this->getJson('/api/v1/me/bookings/incoming')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $incoming->id)->assertJsonPath('data.0.role', 'counterpart');

    $this->actingAs($this->craftsman->user, 'sanctum');
    expect($this->getJson('/api/v1/me/bookings/incoming')->assertOk()->json('data.*.id'))->toBe([$mallorys->id, $this->visit->id]);
    $this->getJson('/api/v1/me/bookings')->assertOk()->assertJsonCount(0, 'data');

    // Naming another account changes nothing.
    $this->actingAs($this->mallory, 'sanctum');
    expect($this->getJson("/api/v1/me/bookings?resident_id={$this->alice->id}&user_id={$this->alice->id}")->assertOk()->json('data.*.id'))->toBe([$incoming->id, $mallorys->id]);
});

it('pages the lists by cursor', function (): void {
    Booking::factory()->count(21)->for($this->alice, 'resident')->create();

    $this->actingAs($this->alice, 'sanctum');
    $first = $this->getJson('/api/v1/me/bookings')->assertOk()->assertJsonCount(20, 'data');
    $this->getJson('/api/v1/me/bookings?cursor='.$first->json('meta.next_cursor'))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.next_cursor', null);
});

it('keeps a brokered viewing between the resident and the platform: its owner never reads it', function (): void {
    $owner = User::factory()->withPhone()->create();
    $brokered = Property::factory()->for($owner)->published()->brokered()->create();
    $viewing = Booking::factory()->of($brokered)->for($this->alice, 'resident')->create();

    $this->actingAs($owner, 'sanctum');
    $this->getJson("/api/v1/bookings/{$viewing->id}")->assertNotFound();
    $this->postJson("/api/v1/bookings/{$viewing->id}/confirm")->assertNotFound();
    $this->getJson('/api/v1/me/bookings/incoming')->assertOk()->assertJsonCount(0, 'data');

    expect($viewing->refresh()->status)->toBe(BookingStatus::Requested);
});
