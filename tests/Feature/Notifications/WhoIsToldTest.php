<?php

declare(strict_types=1);

use App\Domains\Bookings\Actions\DeclineUnansweredBookings;
use App\Domains\Bookings\Actions\MoveBookingAsPlatform;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Models\DeviceToken;
use App\Domains\Identity\Models\User;
use App\Domains\Notifications\Contracts\PushDriver;
use App\Domains\RealEstate\Enums\PropertyPurpose;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Models\PropertyAgreement;
use App\Domains\Services\Models\Provider;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\RecordingPushDriver;

/*
 * Who hears of what, through the API as a resident and a craftsman use it: the side that did not
 * make a change is told, the side that made it is not.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00:00', 'UTC'));
    $this->push = new RecordingPushDriver;
    $this->app->instance(PushDriver::class, $this->push);
    $this->craftsman = Provider::factory()->published()->create(['display_name' => 'أحمد السباك']);
    $this->resident = User::factory()->withPhone()->create();
    DeviceToken::factory()->for($this->resident)->create(['token' => 'resident-device']);
    DeviceToken::factory()->for($this->craftsman->user)->create(['token' => 'craftsman-device']);
});

/**
 * @return list<string>
 */
function typesOf(User $user): array
{
    return DB::table('notifications')->where('notifiable_id', $user->id)->orderBy('created_at')->orderBy('id')->get()
        ->map(static fn (object $row): string => (string) json_decode((string) $row->data, true)['type'])->all();
}

function bookVisit(User $resident, Provider $craftsman): Booking
{
    $id = test()->actingAs($resident, 'sanctum')
        ->postJson("/api/v1/providers/{$craftsman->id}/bookings", ['scheduled_at' => '2026-12-10T15:00:00+02:00', 'address_note' => 'عمارة 12'])
        ->assertCreated()->json('data.id');

    return Booking::query()->findOrFail($id);
}

it('tells the craftsman of a new booking and the resident of every step the craftsman takes', function (): void {
    $booking = bookVisit($this->resident, $this->craftsman);

    expect(typesOf($this->craftsman->user))->toBe(['booking_requested'])
        ->and(typesOf($this->resident))->toBe([]);

    foreach (['confirm', 'on-the-way', 'start', 'complete'] as $move) {
        $this->actingAs($this->craftsman->user, 'sanctum')->postJson("/api/v1/bookings/{$booking->id}/{$move}")->assertOk();
    }

    expect(typesOf($this->resident))->toEqualCanonicalizing(['booking_confirmed', 'booking_on_the_way', 'booking_started', 'booking_completed'])
        ->and(typesOf($this->craftsman->user))->toBe(['booking_requested']);

    $toResident = array_values(array_filter($this->push->sent, static fn (array $sent): bool => $sent['tokens'] === ['resident-device']));

    expect($toResident)->toHaveCount(4)
        ->and($toResident[0]['message']->title)->toBe('الحجز اتأكد')
        ->and($toResident[0]['message']->body)->toBe('حجزك على «أحمد السباك» اتأكد.')
        ->and($toResident[0]['message']->route)->toBe("/bookings/{$booking->id}");
});

it('tells the craftsman when the resident cancels or asks for another time, and the resident when the craftsman does', function (): void {
    $booking = bookVisit($this->resident, $this->craftsman);
    $this->actingAs($this->craftsman->user, 'sanctum')->postJson("/api/v1/bookings/{$booking->id}/confirm")->assertOk();

    $this->actingAs($this->resident, 'sanctum')->postJson("/api/v1/bookings/{$booking->id}/reschedule", ['scheduled_at' => '2026-12-11T15:00:00+02:00', 'reason' => 'مش فاضي'])->assertOk();
    $this->actingAs($this->craftsman->user, 'sanctum')->postJson("/api/v1/bookings/{$booking->id}/confirm")->assertOk();
    $this->actingAs($this->craftsman->user, 'sanctum')->postJson("/api/v1/bookings/{$booking->id}/reschedule", ['scheduled_at' => '2026-12-11T17:00:00+02:00', 'reason' => 'هتأخر'])->assertOk();
    $this->actingAs($this->resident, 'sanctum')->postJson("/api/v1/bookings/{$booking->id}/cancel", ['reason' => 'لقيت حد تاني'])->assertOk();

    expect(typesOf($this->craftsman->user))->toEqualCanonicalizing(['booking_requested', 'booking_rescheduled', 'booking_cancelled_by_resident'])
        ->and(typesOf($this->resident))->toEqualCanonicalizing(['booking_confirmed', 'booking_confirmed', 'booking_rescheduled']);
});

it('tells both sides when the system closes a booking nobody answered, once', function (): void {
    bookVisit($this->resident, $this->craftsman);
    $this->travel(25)->hours();

    resolve(DeclineUnansweredBookings::class)->handle();
    resolve(DeclineUnansweredBookings::class)->handle();

    expect(typesOf($this->resident))->toBe(['booking_unanswered'])
        ->and(typesOf($this->craftsman->user))->toEqualCanonicalizing(['booking_requested', 'booking_unanswered']);
});

it('tells nobody but the resident of a brokered viewing, and never anything of the owner (invariant 2)', function (): void {
    $owner = User::factory()->withPhone('01098765432')->create(['name' => 'صاحب العقار الحقيقي', 'email' => 'real.owner@example.com']);
    DeviceToken::factory()->for($owner)->create(['token' => 'owner-device']);
    $brokered = Property::factory()->for($owner)->published()->brokered()->state(['purpose' => PropertyPurpose::Sale, 'rent_period' => null])->create(['title' => 'شقة 120 متر في الحي السابع']);
    PropertyAgreement::factory()->for($brokered)->create(['owner_name' => 'صاحب العقار الحقيقي', 'owner_phone' => PhoneNumber::from('01098765432')]);
    $sales = User::factory()->admin(AdminRole::Sales)->create(['name' => 'موظف المبيعات']);
    $phone = PhoneNumber::from('01098765432');

    $id = $this->actingAs($this->resident, 'sanctum')
        ->postJson("/api/v1/properties/{$brokered->id}/viewings", ['scheduled_at' => '2026-12-10T15:00:00+02:00'])->assertCreated()->json('data.id');
    $booking = Booking::query()->findOrFail($id);

    resolve(MoveBookingAsPlatform::class)->handle($booking, BookingMove::Confirm, $sales);
    resolve(MoveBookingAsPlatform::class)->handle($booking->refresh(), BookingMove::Complete, $sales);

    expect(typesOf($owner))->toBe([])
        ->and(typesOf($sales))->toBe([])
        ->and(typesOf($this->resident))->toEqualCanonicalizing(['booking_confirmed', 'booking_completed'])
        ->and(array_unique(array_merge(...array_column($this->push->sent, 'tokens'))))->toBe(['resident-device']);

    $everything = json_encode([DB::table('notifications')->pluck('data')->all(), array_map(static fn (array $sent): array => $sent['message']->toArray(), $this->push->sent)], JSON_UNESCAPED_UNICODE);

    expect($everything)->toContain('شقة 120 متر في الحي السابع');

    foreach ([$phone->e164(), $phone->national(), '1098765432', $owner->id, 'real.owner@example.com', 'صاحب العقار الحقيقي', $sales->id, 'موظف المبيعات'] as $trace) {
        expect($everything)->not->toContain($trace);
    }
});

it('tells the craftsman of a review, with the stars and not the reviewer, and the resident of the answer', function (): void {
    $booking = bookVisit($this->resident, $this->craftsman);

    foreach (['confirm', 'start', 'complete'] as $move) {
        $this->actingAs($this->craftsman->user, 'sanctum')->postJson("/api/v1/bookings/{$booking->id}/{$move}")->assertOk();
    }

    $this->push->sent = [];
    $review = $this->actingAs($this->resident, 'sanctum')->postJson("/api/v1/bookings/{$booking->id}/review", ['rating' => 4, 'comment' => 'شغل نضيف'])->assertCreated()->json('data.id');

    $received = $this->craftsman->user->notifications()->get()->firstWhere('data.type', 'review_received');

    expect($received->data)->toMatchArray(['review_id' => $review, 'provider_id' => $this->craftsman->id, 'group' => 'reviews', 'body' => 'ساكن قيّم شغلك 4 من 5.', 'route' => "/providers/{$this->craftsman->id}/reviews"])
        ->and(json_encode($received->data, JSON_UNESCAPED_UNICODE))->not->toContain($this->resident->id)->not->toContain($this->resident->name)
        ->and($this->push->sent)->toHaveCount(1)
        ->and($this->push->sent[0]['tokens'])->toBe(['craftsman-device']);

    $this->actingAs($this->craftsman->user, 'sanctum')->postJson("/api/v1/reviews/{$review}/reply", ['reply' => 'شكرًا ليك'])->assertOk();

    $answered = $this->resident->notifications()->get()->firstWhere('data.type', 'review_answered');

    expect($answered->data)->toMatchArray(['review_id' => $review, 'booking_id' => $booking->id, 'body' => '«أحمد السباك» رد على تقييمك.', 'route' => "/bookings/{$booking->id}"])
        ->and($this->push->sent[1]['tokens'])->toBe(['resident-device']);
});
