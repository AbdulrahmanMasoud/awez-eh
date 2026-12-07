<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\BookingKind;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Commissions\Models\Lead;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserBlock;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Services\Models\Provider;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00:00', 'UTC'));
    $this->craftsman = Provider::factory()->published()->create(['display_name' => 'الأسطى حسن للسباكة']);
    $this->resident = User::factory()->withPhone()->create();
    $this->actingAs($this->resident, 'sanctum');
    $this->visit = [
        'scheduled_at' => '2026-12-10T15:00:00+02:00',
        'note' => 'تسريب في حوض المطبخ.',
        'address_note' => 'عمارة 12، الدور التالت، شقة 5',
        'lat' => 30.370512,
        'lng' => 30.508531,
        'estimated_price' => '350.50',
    ];
});

it('books a craftsman\'s visit: when, where, what for and the price expected', function (): void {
    $response = $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", $this->visit)
        ->assertCreated()
        ->assertJsonPath('data.kind', 'service_visit')
        ->assertJsonPath('data.status', 'requested')
        ->assertJsonPath('data.role', 'resident')
        ->assertJsonPath('data.subject', ['type' => 'provider', 'id' => $this->craftsman->id, 'title' => 'الأسطى حسن للسباكة'])
        ->assertJsonPath('data.counterpart.is_platform', false)
        ->assertJsonPath('data.counterpart.id', $this->craftsman->user_id)
        ->assertJsonPath('data.note', 'تسريب في حوض المطبخ.')
        ->assertJsonPath('data.estimated_price', ['amount' => '350.50', 'currency' => 'EGP'])
        ->assertJsonPath('data.is_urgent', false)
        // The resident reads their own address, exact.
        ->assertJsonPath('data.address', ['note' => 'عمارة 12، الدور التالت، شقة 5', 'location' => ['lat' => 30.370512, 'lng' => 30.508531, 'exact' => true]])
        ->assertJsonPath('data.address_hidden', false);

    $booking = Booking::query()->sole();

    expect($booking->id)->toBe($response->json('data.id'))
        ->and($booking->kind)->toBe(BookingKind::ServiceVisit)
        ->and($booking->counterpart_id)->toBe($this->craftsman->user_id)
        ->and($booking->estimated_price?->isEqualTo(Money::of('350.50', 'EGP')))->toBeTrue()
        // Invariant 3: piasters in a bigint.
        ->and($booking->getRawOriginal('estimated_price'))->toBe(35050)
        ->and($booking->location?->latitude)->toBe(30.370512)
        // A lead is a brokered property's: a visit never writes one.
        ->and(Lead::query()->count())->toBe(0);
});

it('shows the craftsman where to come only from the moment they confirm', function (): void {
    $id = $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", $this->visit)->assertCreated()->json('data.id');

    $this->actingAs($this->craftsman->user, 'sanctum');
    $asked = $this->getJson("/api/v1/bookings/{$id}")
        ->assertOk()
        ->assertJsonPath('data.role', 'counterpart')
        ->assertJsonPath('data.address', null)
        ->assertJsonPath('data.address_hidden', true);
    $listed = $this->getJson('/api/v1/me/bookings/incoming')->assertOk()->assertJsonPath('data.0.address', null);

    foreach ([$asked, $listed] as $response) {
        expect($response->getContent())->not->toContain('30.37')->not->toContain('30.50')->not->toContain('عمارة 12');
    }

    $this->postJson("/api/v1/bookings/{$id}/confirm")
        ->assertOk()
        ->assertJsonPath('data.address.note', 'عمارة 12، الدور التالت، شقة 5')
        ->assertJsonPath('data.address.location', ['lat' => 30.370512, 'lng' => 30.508531, 'exact' => true])
        ->assertJsonPath('data.address_hidden', false);

    // A booking that ended before the visit hides it again.
    $this->postJson("/api/v1/bookings/{$id}/cancel")->assertOk()->assertJsonPath('data.address', null)->assertJsonPath('data.address_hidden', true);
});

it('needs a way to find the place: an address, a pin, or both', function (): void {
    $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", ['scheduled_at' => $this->visit['scheduled_at']])
        ->assertUnprocessable()
        ->assertJsonStructure(['errors' => ['address_note']]);
    $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", ['scheduled_at' => $this->visit['scheduled_at'], 'lat' => 30.37])
        ->assertUnprocessable()
        ->assertJsonStructure(['errors' => ['lng']]);

    $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", ['scheduled_at' => $this->visit['scheduled_at'], 'lat' => 30.37, 'lng' => 30.5])
        ->assertCreated()
        ->assertJsonPath('data.address.note', null);
    $other = Provider::factory()->published()->create();
    $this->postJson("/api/v1/providers/{$other->id}/bookings", ['scheduled_at' => $this->visit['scheduled_at'], 'address_note' => 'فيلا 12'])
        ->assertCreated()
        ->assertJsonPath('data.address', ['note' => 'فيلا 12', 'location' => null])
        ->assertJsonPath('data.estimated_price', null);
});

it('follows this craftsman\'s reply to a request of the resident, and no other reply', function (): void {
    $request = ServiceRequest::factory()->for($this->resident)->create(['area' => RequestArea::Other]);
    $reply = RequestReply::factory()->for($request, 'request')->for($this->craftsman->user)->create();
    // Another craftsman's reply to the same request, this craftsman's reply to someone else's
    // request, and a reply moderators hid.
    $anothers = RequestReply::factory()->for($request, 'request')->create();
    $elsewhere = RequestReply::factory()->for($this->craftsman->user)->create();

    foreach ([$anothers->id, $elsewhere->id, '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'] as $id) {
        $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", [...$this->visit, 'request_reply_id' => $id])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['request_reply_id']]);
    }

    expect(Booking::query()->count())->toBe(0);

    $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", [...$this->visit, 'request_reply_id' => $reply->id])
        ->assertCreated()
        ->assertJsonPath('data.request_reply_id', $reply->id);

    expect(Booking::query()->sole()->requestReply?->is($reply))->toBeTrue()
        ->and($reply->bookings()->count())->toBe(1);
});

it('refuses a reply that was hidden', function (): void {
    $request = ServiceRequest::factory()->for($this->resident)->create(['area' => RequestArea::Other]);
    $reply = RequestReply::factory()->for($request, 'request')->for($this->craftsman->user)->create();
    $reply->forceFill(['hidden_at' => now()])->save();

    $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", [...$this->visit, 'request_reply_id' => $reply->id])->assertUnprocessable();
});

it('refuses a visit the resident cannot book', function (): void {
    // Themselves.
    $own = Provider::factory()->for($this->resident)->published()->create();
    $this->postJson("/api/v1/providers/{$own->id}/bookings", $this->visit)->assertConflict()->assertJsonPath('code', 'action_not_allowed');

    // Not published.
    $pending = Provider::factory()->create();
    $this->postJson("/api/v1/providers/{$pending->id}/bookings", $this->visit)->assertNotFound();

    // Suspended.
    $gone = Provider::factory()->for(User::factory()->withPhone()->suspended())->published()->create();
    $this->postJson("/api/v1/providers/{$gone->id}/bookings", $this->visit)->assertNotFound();

    // A block, whoever blocked.
    $block = UserBlock::factory()->create(['blocker_id' => $this->craftsman->user_id, 'blocked_id' => $this->resident->id]);
    $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", $this->visit)->assertNotFound();
    $block->delete();
    UserBlock::factory()->create(['blocker_id' => $this->resident->id, 'blocked_id' => $this->craftsman->user_id]);
    $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", $this->visit)->assertNotFound();

    // No confirmed number.
    $this->actingAs(User::factory()->create(), 'sanctum');
    $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", $this->visit)->assertForbidden()->assertJsonPath('code', 'phone_required');

    expect(Booking::query()->count())->toBe(0);
});

it('refuses a second visit from the same craftsman while one is not over', function (): void {
    $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", $this->visit)->assertCreated();
    $this->postJson("/api/v1/providers/{$this->craftsman->id}/bookings", [...$this->visit, 'scheduled_at' => '2026-12-11T15:00:00+02:00'])->assertConflict()->assertJsonPath('code', 'already_booked');
});
