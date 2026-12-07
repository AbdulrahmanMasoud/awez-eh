<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingEventKind;
use App\Domains\Bookings\Enums\BookingKind;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Events\BookingRequested;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\BookingEvent;
use App\Domains\Bookings\Settings\BookingsSettings;
use App\Domains\Commissions\Enums\LeadChannel;
use App\Domains\Commissions\Models\Lead;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserBlock;
use App\Domains\RealEstate\Models\Property;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    // 11:00 in Cairo.
    $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00:00', 'UTC'));
    $this->owner = User::factory()->withPhone()->create(['name' => 'صاحب الشقة']);
    $this->property = Property::factory()->for($this->owner)->published()->create(['title' => 'شقة 120 متر في الحي الثاني']);
    $this->resident = User::factory()->withPhone()->create(['name' => 'منى إبراهيم']);
    $this->actingAs($this->resident, 'sanctum');
    $this->at = '2026-12-10T15:00:00+02:00';
});

it('books a viewing with the owner as the other side, and starts its timeline', function (): void {
    Event::fake([BookingRequested::class]);

    $response = $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => $this->at, 'note' => '  ممكن بعد العصر؟  '])
        ->assertCreated()
        ->assertJsonPath('data.kind', 'property_viewing')
        ->assertJsonPath('data.status', 'requested')
        ->assertJsonPath('data.scheduled_at', '2026-12-10T13:00:00Z')
        ->assertJsonPath('data.role', 'resident')
        ->assertJsonPath('data.subject', ['type' => 'property', 'id' => $this->property->id, 'title' => 'شقة 120 متر في الحي الثاني'])
        ->assertJsonPath('data.resident.name', 'منى إبراهيم')
        ->assertJsonPath('data.counterpart.is_platform', false)
        ->assertJsonPath('data.counterpart.id', $this->owner->id)
        ->assertJsonPath('data.counterpart.name', 'صاحب الشقة')
        ->assertJsonPath('data.note', 'ممكن بعد العصر؟')
        ->assertJsonPath('data.allowed_actions', ['cancel', 'reschedule'])
        // A viewing has no address of the resident's.
        ->assertJsonMissingPath('data.address');

    $booking = Booking::query()->sole();
    $event = BookingEvent::query()->sole();

    expect($booking->id)->toBe($response->json('data.id'))
        ->and($booking->kind)->toBe(BookingKind::PropertyViewing)
        ->and($booking->resident_id)->toBe($this->resident->id)
        ->and($booking->counterpart_id)->toBe($this->owner->id)
        ->and($booking->bookable->is($this->property))->toBeTrue()
        ->and($event->booking_id)->toBe($booking->id)
        ->and($event->kind)->toBe(BookingEventKind::Status)
        ->and($event->from_status)->toBeNull()
        ->and($event->to_status)->toBe(BookingStatus::Requested)
        ->and($event->actor_role)->toBe(BookingActor::Resident)
        ->and($event->actor_id)->toBe($this->resident->id)
        // The owner runs it: the platform brought nobody, so there is no lead.
        ->and(Lead::query()->count())->toBe(0);

    Event::assertDispatchedTimes(BookingRequested::class, 1);
    Event::assertDispatched(fn (BookingRequested $requested): bool => $requested->bookingId === $booking->id);
});

it('books a brokered viewing with the platform as the other side and writes its lead', function (): void {
    $brokered = Property::factory()->for($this->owner)->published()->brokered()->create();

    $this->postJson("/api/v1/properties/{$brokered->id}/viewings", ['scheduled_at' => $this->at])
        ->assertCreated()
        ->assertJsonPath('data.counterpart', ['is_platform' => true, 'name' => 'عاوز إيه', 'avatar_url' => null, 'member_since' => null, 'has_confirmed_phone' => true])
        ->assertJsonPath('data.allowed_actions', ['cancel', 'reschedule']);

    $booking = Booking::query()->sole();
    $lead = Lead::query()->sole();

    expect($booking->counterpart_id)->toBeNull()
        ->and($booking->isBrokeredViewing())->toBeTrue()
        ->and($lead->channel)->toBe(LeadChannel::Viewing)
        ->and($lead->property_id)->toBe($brokered->id)
        ->and($lead->resident_id)->toBe($this->resident->id)
        ->and($lead->source?->is($booking))->toBeTrue();
});

it('keeps no brokered booking when its lead cannot be written', function (): void {
    $brokered = Property::factory()->for($this->owner)->published()->brokered()->create();
    Lead::creating(fn (): never => throw new RuntimeException('The lead could not be written.'));

    $this->postJson("/api/v1/properties/{$brokered->id}/viewings", ['scheduled_at' => $this->at])->assertServerError();

    // Invariant 2: one transaction, so neither exists without the other.
    expect(Booking::query()->count())->toBe(0)
        ->and(BookingEvent::query()->count())->toBe(0)
        ->and(Lead::query()->count())->toBe(0);
});

it('refuses a viewing of what the resident cannot book', function (): void {
    // Their own property.
    $own = Property::factory()->for($this->resident)->published()->create();
    $this->postJson("/api/v1/properties/{$own->id}/viewings", ['scheduled_at' => $this->at])->assertConflict()->assertJsonPath('code', 'action_not_allowed');

    // Not published.
    $pending = Property::factory()->for($this->owner)->create();
    $this->postJson("/api/v1/properties/{$pending->id}/viewings", ['scheduled_at' => $this->at])->assertNotFound();

    // Its owner is suspended.
    $gone = Property::factory()->for(User::factory()->withPhone()->suspended())->published()->create();
    $this->postJson("/api/v1/properties/{$gone->id}/viewings", ['scheduled_at' => $this->at])->assertNotFound();

    expect(Booking::query()->count())->toBe(0);
});

it('answers as if the property were not there with a block between the two, whoever blocked', function (): void {
    $block = UserBlock::factory()->create(['blocker_id' => $this->owner->id, 'blocked_id' => $this->resident->id]);
    $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => $this->at])->assertNotFound();

    $block->delete();
    UserBlock::factory()->create(['blocker_id' => $this->resident->id, 'blocked_id' => $this->owner->id]);
    $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => $this->at])->assertNotFound();

    expect(Booking::query()->count())->toBe(0);
});

it('needs a signed-in account with a confirmed number', function (): void {
    $this->actingAs(User::factory()->create(), 'sanctum');
    $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => $this->at])->assertForbidden()->assertJsonPath('code', 'phone_required');

    app('auth')->forgetGuards();
    $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => $this->at])->assertUnauthorized();

    expect(Booking::query()->count())->toBe(0);
});

it('allows one booking not yet over per property, and so many in all', function (): void {
    BookingsSettings::fake(['open_bookings_per_resident' => 2, 'open_bookings_per_pair' => 1]);

    $first = $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => $this->at])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => '2026-12-11T15:00:00+02:00'])
        ->assertConflict()
        ->assertJsonPath('code', 'already_booked')
        ->assertJsonPath('message', 'عندك حجز لسه شغال هنا. تابعه من حجوزاتي.');

    $second = Property::factory()->published()->create();
    $third = Property::factory()->published()->create();
    $this->postJson("/api/v1/properties/{$second->id}/viewings", ['scheduled_at' => $this->at])->assertCreated();
    $this->postJson("/api/v1/properties/{$third->id}/viewings", ['scheduled_at' => $this->at])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'too_many_open_bookings')
        ->assertJsonPath('errors.limit', 2);

    // A booking that is over frees its place, for the property and in all.
    $this->postJson("/api/v1/bookings/{$first}/cancel")->assertOk();
    $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => $this->at])->assertCreated();

    expect(Booking::query()->count())->toBe(3);
});

it('takes a time that is to come, not too far, and inside the hours of the settings', function (string $at, string $reason, string $message): void {
    $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => $at])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'bad_booking_time')
        ->assertJsonPath('message', $message)
        ->assertJsonPath('errors', ['reason' => $reason, 'from_hour' => 9, 'to_hour' => 21, 'ahead_days' => 30, 'timezone' => 'Africa/Cairo']);

    expect(Booking::query()->count())->toBe(0);
})->with([
    'an hour ago' => ['2026-12-08T10:00:00+02:00', 'past', 'اختار ميعاد لسه جاي.'],
    'in two months' => ['2027-02-08T15:00:00+02:00', 'too_far', 'الميعاد بعيد قوي. اختار ميعاد أقرب.'],
    'at night' => ['2026-12-10T23:00:00+02:00', 'outside_hours', 'الميعاد ده بره مواعيد الحجز. اختار ساعة تانية.'],
    // 20:00 UTC is 22:00 in Cairo.
    'at night, said in UTC' => ['2026-12-10T20:00:00Z', 'outside_hours', 'الميعاد ده بره مواعيد الحجز. اختار ساعة تانية.'],
]);

it('follows the hours an admin sets', function (): void {
    BookingsSettings::fake(['day_starts_at_hour' => 12, 'day_ends_at_hour' => 14, 'book_ahead_days' => 3]);

    $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => '2026-12-10T15:00:00+02:00'])->assertUnprocessable()->assertJsonPath('errors.reason', 'outside_hours')->assertJsonPath('errors.to_hour', 14);
    $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => '2026-12-13T13:00:00+02:00'])->assertUnprocessable()->assertJsonPath('errors.reason', 'too_far');
    $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => '2026-12-10T13:00:00+02:00'])->assertCreated();
});

it('reads a time only with its offset', function (mixed $at): void {
    $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => $at])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['scheduled_at']]);
})->with([
    'nothing' => [null],
    'no offset' => ['2026-12-10 15:00:00'],
    'a date only' => ['2026-12-10'],
    'words' => ['بكرة العصر'],
]);

it('reads the time a browser sends, with milliseconds', function (): void {
    $this->postJson("/api/v1/properties/{$this->property->id}/viewings", ['scheduled_at' => '2026-12-10T13:00:00.000Z'])
        ->assertCreated()
        ->assertJsonPath('data.scheduled_at', '2026-12-10T13:00:00Z');
});
