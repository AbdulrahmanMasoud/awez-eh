<?php

declare(strict_types=1);

use App\Domains\Bookings\Actions\DeclineUnansweredBookings;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Identity\Models\DeviceToken;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserBlock;
use App\Domains\Media\Actions\StoreUpload;
use App\Domains\Notifications\Contracts\PushDriver;
use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Models\NotificationMute;
use App\Domains\Services\Models\Trade;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Images;
use Tests\Support\RecordingPushDriver;
use Tests\Support\UrgentScene;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 20:00:00', 'UTC'));
    Storage::fake('public');
    Storage::fake('local');
    $this->push = new RecordingPushDriver;
    $this->app->instance(PushDriver::class, $this->push);
    $this->plumbing = Trade::factory()->create(['name_ar' => 'سباك']);
    $this->resident = User::factory()->withPhone()->create();
    $this->actingAs($this->resident, 'sanctum');
});

it('opens an urgent request with a trade and no craftsman, and asks the nearest three', function (): void {
    $far = UrgentScene::craftsman($this->plumbing, 3300);
    $near = UrgentScene::craftsman($this->plumbing, 200);
    $third = UrgentScene::craftsman($this->plumbing, 1100);
    $second = UrgentScene::craftsman($this->plumbing, 550);
    $fourth = UrgentScene::craftsman($this->plumbing, 2200);

    $response = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))
        ->assertCreated()
        ->assertJsonPath('data.stage', 'searching')
        ->assertJsonPath('data.status', 'requested')
        ->assertJsonPath('data.trade', ['id' => $this->plumbing->id, 'name' => 'سباك'])
        ->assertJsonPath('data.round', 1)
        ->assertJsonPath('data.max_rounds', 3)
        ->assertJsonPath('data.asked', 3)
        ->assertJsonPath('data.offers', [])
        ->assertJsonPath('data.accepted_provider_id', null)
        ->assertJsonPath('data.expires_at', '2026-12-13T20:30:00Z')
        ->assertJsonPath('data.allowed_actions', ['cancel'])
        ->assertJsonPath('data.address.location', ['lat' => 30.3705, 'lng' => 30.5085, 'exact' => true]);

    $booking = Booking::query()->sole();

    expect($booking->id)->toBe($response->json('data.id'))
        ->and($booking->is_urgent)->toBeTrue()
        ->and($booking->bookable_id)->toBeNull()
        ->and($booking->counterpart_id)->toBeNull()
        ->and($booking->trade_id)->toBe($this->plumbing->id)
        ->and($booking->status)->toBe(BookingStatus::Requested)
        ->and($booking->timeline()->count())->toBe(1)
        // By where they are now, nearest first.
        ->and(UrgentScene::asked($booking, 1))->toBe([$near->id, $second->id, $third->id])
        ->and(UrgentDispatch::query()->whereIn('provider_id', [$fourth->id, $far->id])->exists())->toBeFalse();

    $row = UrgentDispatch::query()->where('provider_id', $near->id)->sole();

    expect($row->distance_m)->toBeGreaterThan(190)->toBeLessThan(210)
        ->and($row->notified_at->toIso8601ZuluString())->toBe('2026-12-13T20:00:00Z')
        ->and($row->answer)->toBeNull();

    foreach ([$near, $second, $third] as $asked) {
        expect(UrgentScene::told($asked->user))->toBe(['urgent_asked']);
    }

    $notice = $near->user->notifications()->sole();

    expect($notice->data)->toMatchArray([
        'type' => 'urgent_asked',
        'booking_id' => $booking->id,
        'group' => 'bookings',
        'subject_id' => $booking->id,
        'route' => "/me/provider/urgent/{$booking->id}",
        'ignores_mutes' => '1',
    ])
        ->and($notice->data['body'])->toContain('سباك')
        ->and(UrgentScene::told($fourth->user))->toBe([])
        ->and(UrgentScene::told($this->resident))->toBe([]);
});

it('orders by where the craftsman is now, not by where their profile says they work', function (): void {
    // Works from next door but is out across town; the other works from afar and stands at the door.
    $away = UrgentScene::craftsman($this->plumbing, 4000, ['location' => UrgentScene::north(50)]);
    $here = UrgentScene::craftsman($this->plumbing, 100, ['location' => UrgentScene::north(8000)]);

    $settings = resolve(UrgentSettings::class);
    $settings->providers_per_round = 1;
    $settings->save();

    $id = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');

    expect(UrgentScene::asked($id, 1))->toBe([$here->id])
        ->and($away->user->notifications()->count())->toBe(0);
});

it('asks nobody who may not be asked', function (): void {
    $asked = UrgentScene::craftsman($this->plumbing, 2500);

    // Standing at the door, but their own service radius does not reach the pin.
    $outOfRadius = UrgentScene::craftsman($this->plumbing, 50, ['location' => UrgentScene::north(25_000), 'service_radius_m' => 3000]);
    $blockedByResident = UrgentScene::craftsman($this->plumbing, 60);
    UserBlock::factory()->between($this->resident, $blockedByResident->user)->create();
    $blockedResident = UrgentScene::craftsman($this->plumbing, 70);
    UserBlock::factory()->between($blockedResident->user, $this->resident)->create();
    $otherTrade = UrgentScene::craftsman(Trade::factory()->create(), 80);
    $unavailable = UrgentScene::craftsman($this->plumbing, 90, ['is_available' => false, 'current_location' => null, 'available_since' => null]);
    $unverified = UrgentScene::craftsman($this->plumbing, 100, ['verification' => 'unverified', 'verified_at' => null]);
    $paused = UrgentScene::craftsman($this->plumbing, 110, ['status' => 'paused']);
    $stale = UrgentScene::craftsman($this->plumbing, 120, ['available_since' => CarbonImmutable::now()->subHours(8)]);
    $suspended = UrgentScene::craftsman($this->plumbing, 130, ['user_id' => User::factory()->withPhone()->suspended()]);
    $own = UrgentScene::craftsman($this->plumbing, 10, ['user_id' => $this->resident->id]);

    $id = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->assertJsonPath('data.asked', 1)->json('data.id');

    expect(UrgentScene::asked($id, 1))->toBe([$asked->id]);

    foreach ([$outOfRadius, $blockedByResident, $blockedResident, $otherTrade, $unavailable, $unverified, $paused, $stale, $suspended, $own] as $skipped) {
        expect($skipped->user->notifications()->count())->toBe(0);
    }
});

it('asks unverified craftsmen too once the setting allows it', function (): void {
    $unverified = UrgentScene::craftsman($this->plumbing, 100, ['verification' => 'unverified', 'verified_at' => null]);
    $settings = resolve(UrgentSettings::class);
    $settings->require_verified = false;
    $settings->save();

    $id = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');

    expect(UrgentScene::asked($id, 1))->toBe([$unverified->id]);
});

it('pushes the urgent job to an available craftsman even with bookings muted, and nothing else through the mute', function (): void {
    $craftsman = UrgentScene::craftsman($this->plumbing, 200);
    DeviceToken::factory()->create(['user_id' => $craftsman->user_id, 'token' => 'craftsman-device']);
    DeviceToken::factory()->create(['user_id' => $this->resident->id, 'token' => 'resident-device']);
    NotificationMute::query()->upsert([
        ['id' => (string) str()->uuid7(), 'user_id' => $craftsman->user_id, 'group' => NotificationGroup::Bookings->value, 'created_at' => now(), 'updated_at' => now()],
        ['id' => (string) str()->uuid7(), 'user_id' => $this->resident->id, 'group' => NotificationGroup::Bookings->value, 'created_at' => now(), 'updated_at' => now()],
    ], ['user_id', 'group']);

    $id = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');

    expect($this->push->sent)->toHaveCount(1)
        ->and($this->push->sent[0]['tokens'])->toBe(['craftsman-device'])
        ->and($this->push->sent[0]['message']->kind)->toBe('urgent_asked')
        ->and($this->push->sent[0]['message']->route)->toBe("/me/provider/urgent/{$id}");

    // The offer is news like any other: the resident muted bookings, so it waits in the list.
    $this->actingAs($craftsman->user, 'sanctum')->postJson("/api/v1/urgent/{$id}/offer", ['eta_minutes' => 20])->assertOk();

    expect($this->push->sent)->toHaveCount(1)
        ->and(UrgentScene::told($this->resident))->toBe(['urgent_offered']);
});

it('closes the request at once when no craftsman can be asked, and points the resident to writing a request', function (): void {
    $id = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');

    $this->getJson("/api/v1/urgent/{$id}")
        ->assertOk()
        ->assertJsonPath('data.stage', 'unanswered')
        ->assertJsonPath('data.status', 'declined')
        ->assertJsonPath('data.asked', 0)
        ->assertJsonPath('data.expires_at', null)
        ->assertJsonPath('data.allowed_actions', []);

    $notice = $this->resident->notifications()->sole();

    expect($notice->data)->toMatchArray(['type' => 'booking_urgent_unanswered', 'booking_id' => $id, 'route' => '/requests/new'])
        ->and(Booking::query()->sole()->timeline()->latest('id')->first()?->actor_role->value)->toBe('system');
});

it('takes one urgent request at a time, and so many a day', function (): void {
    UrgentScene::craftsman($this->plumbing, 200);

    $first = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');
    $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertConflict()->assertJsonPath('code', 'urgent_already_open');

    $this->postJson("/api/v1/bookings/{$first}/cancel")->assertOk();
    $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated();
    $this->postJson('/api/v1/bookings/'.Booking::query()->seekingCraftsman()->sole()->id.'/cancel')->assertOk();
    $third = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');
    $this->postJson("/api/v1/bookings/{$third}/cancel")->assertOk();

    $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'too_many_urgent_requests')
        ->assertJsonPath('errors.limit', 3);

    // A day after the first, one more.
    $this->travel(24)->hours();
    $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated();

    expect(Booking::query()->count())->toBe(4);
});

it('refuses a second open urgent request in the table itself', function (): void {
    Booking::factory()->urgent($this->plumbing)->create(['resident_id' => $this->resident->id]);

    expect(fn () => Booking::factory()->urgent($this->plumbing)->create(['resident_id' => $this->resident->id]))
        ->toThrow(QueryException::class);
});

it('lets only an urgent visit nobody took be without a craftsman (the CHECK on the table)', function (): void {
    $ordinary = Booking::factory()->create();
    $urgent = Booking::factory()->urgent($this->plumbing)->create();

    expect(fn () => DB::table('bookings')->where('id', $ordinary->id)->update(['bookable_id' => null]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('bookings')->where('id', $urgent->id)->update(['status' => 'confirmed']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('bookings')->where('id', $urgent->id)->update(['trade_id' => null]))->toThrow(QueryException::class);
});

it('validates the request and needs a confirmed number', function (): void {
    $this->postJson('/api/v1/urgent', [])->assertUnprocessable()->assertJsonValidationErrors(['trade_id', 'lat', 'lng']);
    $this->postJson('/api/v1/urgent', [...UrgentScene::request($this->plumbing), 'trade_id' => Trade::factory()->create(['is_active' => false])->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['trade_id']);
    $this->postJson('/api/v1/urgent', [...UrgentScene::request($this->plumbing), 'note' => str_repeat('ا', 501)])
        ->assertUnprocessable()->assertJsonValidationErrors(['note']);

    $this->actingAs(User::factory()->create(['phone' => null, 'phone_verified_at' => null]), 'sanctum');
    $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertForbidden()->assertJsonPath('code', 'phone_required');

    expect(Booking::query()->count())->toBe(0);
});

it('carries up to three photos of the job, shown to the craftsmen asked', function (): void {
    $craftsman = UrgentScene::craftsman($this->plumbing, 200);
    $uploads = array_map(fn (): string => resolve(StoreUpload::class)->handle($this->resident, Images::file(Images::jpeg()))->id, range(1, 4));

    $this->postJson('/api/v1/urgent', [...UrgentScene::request($this->plumbing), 'photos' => $uploads])
        ->assertUnprocessable()->assertJsonPath('code', 'too_many_files');

    expect(Booking::query()->count())->toBe(0);

    $this->postJson('/api/v1/urgent', [...UrgentScene::request($this->plumbing), 'photos' => array_slice($uploads, 0, 2)])
        ->assertCreated()
        ->assertJsonCount(2, 'data.photos');

    $this->actingAs($craftsman->user, 'sanctum')->getJson('/api/v1/me/provider/urgent')->assertOk()->assertJsonCount(2, 'data.0.photos');
});

it('shows the request to the resident who made it only', function (): void {
    $craftsman = UrgentScene::craftsman($this->plumbing, 200);
    $id = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');
    $ordinary = Booking::factory()->create(['resident_id' => $this->resident->id]);

    $this->getJson("/api/v1/urgent/{$id}")->assertOk()->assertJsonPath('data.id', $id);
    // An ordinary booking is not an urgent request.
    $this->getJson("/api/v1/urgent/{$ordinary->id}")->assertNotFound();

    foreach ([User::factory()->withPhone()->create(), $craftsman->user] as $other) {
        $this->actingAs($other, 'sanctum');
        $this->getJson("/api/v1/urgent/{$id}")->assertNotFound();
        $this->getJson("/api/v1/bookings/{$id}")->assertNotFound();
        $this->postJson("/api/v1/urgent/{$id}/accept/{$craftsman->id}")->assertNotFound();
        $this->postJson("/api/v1/bookings/{$id}/cancel")->assertNotFound();
    }
});

it('reads as a booking with nobody on the other side yet, which has no time to move', function (): void {
    UrgentScene::craftsman($this->plumbing, 200);
    $id = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');

    $this->getJson("/api/v1/bookings/{$id}")
        ->assertOk()
        ->assertJsonPath('data.is_urgent', true)
        ->assertJsonPath('data.subject', null)
        ->assertJsonPath('data.counterpart', null)
        ->assertJsonPath('data.allowed_actions', ['cancel']);
    $this->getJson('/api/v1/me/bookings')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.counterpart', null);

    $this->postJson("/api/v1/bookings/{$id}/reschedule", ['scheduled_at' => '2026-12-15T15:00:00+02:00', 'reason' => 'مش فاضي دلوقتي'])
        ->assertConflict()->assertJsonPath('code', 'booking_move_not_allowed');
});

it('is withdrawn through the booking\'s cancel, and the craftsmen who could still answer are told', function (): void {
    $offered = UrgentScene::craftsman($this->plumbing, 200);
    $waiting = UrgentScene::craftsman($this->plumbing, 500);
    $declined = UrgentScene::craftsman($this->plumbing, 900);
    $id = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');

    $this->actingAs($offered->user, 'sanctum')->postJson("/api/v1/urgent/{$id}/offer", ['eta_minutes' => 20])->assertOk();
    $this->actingAs($declined->user, 'sanctum')->postJson("/api/v1/urgent/{$id}/decline")->assertOk();

    $this->actingAs($this->resident, 'sanctum')->postJson("/api/v1/bookings/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled_by_resident');

    $this->getJson("/api/v1/urgent/{$id}")->assertOk()->assertJsonPath('data.stage', 'cancelled')->assertJsonPath('data.allowed_actions', []);

    expect(UrgentScene::told($offered->user))->toBe(['urgent_asked', 'urgent_withdrawn'])
        ->and(UrgentScene::told($waiting->user))->toBe(['urgent_asked', 'urgent_withdrawn'])
        ->and(UrgentScene::told($declined->user))->toBe(['urgent_asked'])
        ->and(UrgentDispatch::query()->where('provider_id', $waiting->id)->sole()->answer)->toBe(UrgentAnswer::Timeout);

    // Nobody answers a request that is gone.
    $this->actingAs($waiting->user, 'sanctum')->postJson("/api/v1/urgent/{$id}/offer", ['eta_minutes' => 20])->assertConflict()->assertJsonPath('code', 'urgent_closed');
    $this->getJson('/api/v1/me/provider/urgent')->assertOk()->assertJsonCount(0, 'data');
});

it('is left alone by the job that declines ordinary bookings nobody answered', function (): void {
    UrgentScene::craftsman($this->plumbing, 200);
    $id = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');

    // Its time is now, which for an ordinary booking is past the last minutes it may wait.
    expect(resolve(DeclineUnansweredBookings::class)->handle())->toBe(0)
        ->and(Booking::query()->findOrFail($id)->status)->toBe(BookingStatus::Requested);
});
