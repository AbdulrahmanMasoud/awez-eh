<?php

declare(strict_types=1);

use App\Domains\Bookings\Actions\MoveBooking;
use App\Domains\Bookings\Actions\RescheduleBooking;
use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Commissions\Models\Lead;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Enums\PropertyPurpose;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Models\PropertyAgreement;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;

/*
 * Invariant 2: from asking for a viewing of a property the platform brokers to its end, no
 * answer of the API names or reaches the owner: not their number, id, email or name.
 */

it('never shows a brokered owner\'s number, id, email or name in any booking answer', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00:00', 'UTC'));
    $owner = User::factory()->withPhone('01098765432')->create(['name' => 'صاحب العقار الحقيقي', 'email' => 'real.owner@example.com']);
    $brokered = Property::factory()->for($owner)->published()->brokered()->state(['purpose' => PropertyPurpose::Sale, 'rent_period' => null])->create();
    PropertyAgreement::factory()->for($brokered)->create(['owner_name' => 'صاحب العقار الحقيقي', 'owner_phone' => PhoneNumber::from('01098765432')]);
    $phone = PhoneNumber::from('01098765432');
    $traces = [$phone->e164(), ltrim($phone->e164(), '+'), $phone->national(), '1098765432', $owner->id, 'real.owner@example.com', 'صاحب العقار الحقيقي'];
    $sales = User::factory()->admin(AdminRole::Sales)->create(['name' => 'موظف المبيعات']);
    $resident = User::factory()->withPhone()->create();
    $this->actingAs($resident, 'sanctum');

    $responses = ['book' => $this->postJson("/api/v1/properties/{$brokered->id}/viewings", ['scheduled_at' => '2026-12-10T15:00:00+02:00', 'note' => 'عايز أشوفها'])->assertCreated()];
    $booking = Booking::query()->sole();
    $responses['show, asked for'] = $this->getJson("/api/v1/bookings/{$booking->id}")->assertOk();
    $responses['list'] = $this->getJson('/api/v1/me/bookings')->assertOk()->assertJsonCount(1, 'data');

    // The sales team answers in the panel, as the platform.
    resolve(MoveBooking::class)->handle($booking, BookingMove::Confirm, BookingActor::Platform, $sales, 'تم التنسيق مع المالك');
    $responses['show, confirmed'] = $this->getJson("/api/v1/bookings/{$booking->id}")->assertOk()->assertJsonPath('data.timeline.1.by', 'platform');
    resolve(RescheduleBooking::class)->handle($booking, BookingActor::Platform, $sales, CarbonImmutable::parse('2026-12-11 13:00:00', 'UTC'), 'المالك مش متاح في الميعاد ده');
    $responses['show, moved by the platform'] = $this->getJson("/api/v1/bookings/{$booking->id}")->assertOk()->assertJsonPath('data.status', 'confirmed');
    $responses['reschedule'] = $this->postJson("/api/v1/bookings/{$booking->id}/reschedule", ['scheduled_at' => '2026-12-12T15:00:00+02:00', 'reason' => 'مش فاضي يومها'])->assertOk();
    $responses['list, confirmed'] = $this->getJson('/api/v1/me/bookings?status=requested')->assertOk()->assertJsonCount(1, 'data');
    $responses['cancel'] = $this->postJson("/api/v1/bookings/{$booking->id}/cancel", ['note' => 'غيرت رأيي'])->assertOk();
    $responses['incoming'] = $this->getJson('/api/v1/me/bookings/incoming')->assertOk();

    foreach ($responses as $name => $response) {
        $body = (string) $response->getContent();

        expect($response->json('data.counterpart.is_platform') ?? $response->json('data.0.counterpart.is_platform') ?? true)->toBeTrue("{$name} names a counterpart that is not the platform");

        foreach ($traces as $trace) {
            expect(str_contains($body, $trace))->toBeFalse("{$name} shows {$trace}");
        }

        // Nor who of the staff answered: the platform is one voice.
        expect(str_contains($body, $sales->id))->toBeFalse("{$name} shows the staff member's id")
            ->and(str_contains($body, 'موظف المبيعات'))->toBeFalse("{$name} shows the staff member's name");
    }

    // One viewing, one lead, whatever happened to the booking afterwards.
    expect(Lead::query()->count())->toBe(1)
        ->and(Lead::query()->sole()->source?->is($booking))->toBeTrue();
});
