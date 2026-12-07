<?php

declare(strict_types=1);

use App\Domains\Bookings\Actions\AcceptUrgentOffer;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Enums\UrgentStep;
use App\Domains\Bookings\Exceptions\UrgentClosed;
use App\Domains\Bookings\Jobs\DispatchUrgent;
use App\Domains\Bookings\Jobs\SweepUrgent;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserBlock;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Support\UrgentScene;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 20:00:00', 'UTC'));
    $this->plumbing = Trade::factory()->create(['name_ar' => 'سباك']);
    $this->resident = User::factory()->withPhone()->create();
    // Nine plumbers, each 300 m farther than the last: three rounds of three.
    $this->plumbers = collect(range(1, 9))->map(fn (int $n): Provider => UrgentScene::craftsman($this->plumbing, $n * 300));
    $this->actingAs($this->resident, 'sanctum');
    $this->id = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');
});

/** Answers as the craftsman, then goes back to being the resident. */
function urgentAnswer(Provider $plumber, string $bookingId, string $answer, array $body = []): TestResponse
{
    $response = test()->actingAs($plumber->user, 'sanctum')->postJson("/api/v1/urgent/{$bookingId}/{$answer}", $body);
    test()->actingAs(test()->resident, 'sanctum');

    return $response;
}

it('takes an offer inside the window: when the craftsman would arrive, and for how much', function (): void {
    $this->travel(179)->seconds();

    urgentAnswer($this->plumbers[0], $this->id, 'offer', ['eta_minutes' => 25, 'price' => '300.50'])
        ->assertOk()
        ->assertJsonPath('data.booking_id', $this->id)
        ->assertJsonPath('data.state', 'offered')
        ->assertJsonPath('data.eta_minutes', 25)
        ->assertJsonPath('data.price', ['amount' => '300.50', 'currency' => 'EGP'])
        ->assertJsonPath('data.allowed_actions', []);

    $row = UrgentDispatch::query()->where('provider_id', $this->plumbers[0]->id)->sole();

    expect($row->answer)->toBe(UrgentAnswer::Offer)
        ->and($row->answered_at?->toIso8601ZuluString())->toBe('2026-12-13T20:02:59Z')
        ->and($row->price?->isEqualTo(Money::of('300.50', 'EGP')))->toBeTrue()
        // Invariant 3: piasters in a bigint.
        ->and($row->getRawOriginal('price'))->toBe(30050)
        ->and(UrgentScene::told($this->resident))->toBe(['urgent_offered']);

    $this->getJson("/api/v1/urgent/{$this->id}")
        ->assertOk()
        ->assertJsonPath('data.stage', 'choosing')
        ->assertJsonCount(1, 'data.offers')
        ->assertJsonPath('data.offers.0.provider.id', $this->plumbers[0]->id)
        ->assertJsonPath('data.offers.0.provider.display_name', $this->plumbers[0]->display_name)
        ->assertJsonPath('data.offers.0.provider.verified', true)
        ->assertJsonPath('data.offers.0.provider.badges', ['verified'])
        ->assertJsonPath('data.offers.0.eta_minutes', 25)
        ->assertJsonPath('data.offers.0.price', ['amount' => '300.50', 'currency' => 'EGP'])
        // 300 m away, to the nearest 100: never where the craftsman is.
        ->assertJsonPath('data.offers.0.distance_m', 300);
});

it('takes an offer with no price: it is said after the inspection', function (): void {
    urgentAnswer($this->plumbers[1], $this->id, 'offer', ['eta_minutes' => 10])->assertOk()->assertJsonPath('data.price', null);

    $this->getJson("/api/v1/urgent/{$this->id}")->assertJsonPath('data.offers.0.price', null)->assertJsonPath('data.offers.0.distance_m', 600);
});

it('refuses an answer the moment the window ends', function (string $answer): void {
    $this->travel(180)->seconds();

    urgentAnswer($this->plumbers[0], $this->id, $answer, ['eta_minutes' => 25])->assertConflict()->assertJsonPath('code', 'urgent_window_closed');

    expect(UrgentDispatch::query()->where('provider_id', $this->plumbers[0]->id)->sole()->answer)->toBeNull();
})->with(['offer', 'decline']);

it('refuses an answer after the round was closed', function (): void {
    $this->travel(200)->seconds();
    UrgentScene::advance($this->id);

    expect(UrgentDispatch::query()->where('provider_id', $this->plumbers[0]->id)->sole()->answer)->toBe(UrgentAnswer::Timeout);

    urgentAnswer($this->plumbers[0], $this->id, 'offer', ['eta_minutes' => 25])->assertConflict()->assertJsonPath('code', 'urgent_window_closed');
});

it('takes one answer from each craftsman', function (): void {
    urgentAnswer($this->plumbers[0], $this->id, 'decline')->assertOk()->assertJsonPath('data.state', 'declined');
    urgentAnswer($this->plumbers[0], $this->id, 'offer', ['eta_minutes' => 25])->assertConflict()->assertJsonPath('code', 'urgent_already_answered');

    urgentAnswer($this->plumbers[1], $this->id, 'offer', ['eta_minutes' => 25])->assertOk();
    urgentAnswer($this->plumbers[1], $this->id, 'decline')->assertConflict()->assertJsonPath('code', 'urgent_already_answered');
    urgentAnswer($this->plumbers[1], $this->id, 'offer', ['eta_minutes' => 15])->assertConflict();

    expect(UrgentDispatch::query()->where('provider_id', $this->plumbers[1]->id)->sole()->eta_minutes)->toBe(25);
});

it('keeps the time to arrive inside the settings', function (mixed $eta): void {
    urgentAnswer($this->plumbers[0], $this->id, 'offer', ['eta_minutes' => $eta])->assertUnprocessable()->assertJsonValidationErrors(['eta_minutes']);
})->with([9, 91, 'soon', null]);

it('hides an urgent request from every craftsman who was not asked about it', function (): void {
    // The fourth nearest was not asked in round one.
    urgentAnswer($this->plumbers[3], $this->id, 'offer', ['eta_minutes' => 25])->assertNotFound();
    urgentAnswer($this->plumbers[3], $this->id, 'decline')->assertNotFound();

    $stranger = Provider::factory()->published()->verified()->create();
    urgentAnswer($stranger, $this->id, 'offer', ['eta_minutes' => 25])->assertNotFound();

    $this->actingAs(User::factory()->withPhone()->create(), 'sanctum')->postJson("/api/v1/urgent/{$this->id}/offer", ['eta_minutes' => 25])->assertNotFound();
});

it('lists to a craftsman the urgent requests they are in now, about where and how far', function (): void {
    $this->actingAs($this->plumbers[2]->user, 'sanctum');

    $this->getJson('/api/v1/me/provider/urgent')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.booking_id', $this->id)
        ->assertJsonPath('data.0.state', 'waiting')
        ->assertJsonPath('data.0.trade.name', 'سباك')
        ->assertJsonPath('data.0.note', 'ماسورة المطبخ اتكسرت والمية مغرقة الأرض.')
        // The pin to about 100 m; the address comes with the booking.
        ->assertJsonPath('data.0.area', ['lat' => 30.371, 'lng' => 30.509, 'exact' => false])
        ->assertJsonPath('data.0.distance_m', 900)
        ->assertJsonPath('data.0.round', 1)
        ->assertJsonPath('data.0.asked_at', '2026-12-13T20:00:00Z')
        ->assertJsonPath('data.0.answer_until', '2026-12-13T20:03:00Z')
        ->assertJsonPath('data.0.allowed_actions', ['offer', 'decline'])
        ->assertJsonMissingPath('data.0.address')
        ->assertJsonMissingPath('data.0.resident');

    expect($this->getJson('/api/v1/me/provider/urgent')->getContent())->not->toContain('عمارة 12')->not->toContain('30.3705');

    // One who was not asked sees nothing.
    $this->actingAs($this->plumbers[5]->user, 'sanctum')->getJson('/api/v1/me/provider/urgent')->assertOk()->assertJsonCount(0, 'data');
});

it('asks the next three when the window ends with no offer, up to three rounds, then gives up', function (): void {
    expect(UrgentScene::asked($this->id, 1))->toBe($this->plumbers->take(3)->pluck('id')->all())
        // Inside the window nothing moves.
        ->and(UrgentScene::advance($this->id))->toBe(UrgentStep::Wait);

    $this->travel(180)->seconds();
    SweepUrgent::dispatchSync();

    expect(UrgentScene::asked($this->id, 2))->toBe($this->plumbers->slice(3, 3)->pluck('id')->all())
        ->and(UrgentDispatch::query()->where('round', 1)->pluck('answer')->unique()->all())->toBe([UrgentAnswer::Timeout])
        ->and(UrgentDispatch::query()->where('round', 2)->min('notified_at'))->toBe('2026-12-13 20:03:00');

    $this->getJson("/api/v1/urgent/{$this->id}")->assertJsonPath('data.round', 2)->assertJsonPath('data.asked', 6)->assertJsonPath('data.stage', 'searching');

    // The second round has its own three minutes.
    $this->travel(179)->seconds();
    expect(UrgentScene::advance($this->id))->toBe(UrgentStep::Wait);

    $this->travel(1)->seconds();
    expect(UrgentScene::advance($this->id))->toBe(UrgentStep::AskNext)
        ->and(UrgentScene::asked($this->id, 3))->toBe($this->plumbers->slice(6, 3)->pluck('id')->all());

    $this->travel(180)->seconds();
    expect(UrgentScene::advance($this->id))->toBe(UrgentStep::GiveUp);

    $booking = Booking::query()->findOrFail($this->id);
    $last = $booking->timeline()->get()->last();

    expect($booking->status)->toBe(BookingStatus::Declined)
        ->and($last?->actor_role->value)->toBe('system')
        ->and($last?->actor_id)->toBeNull()
        ->and(UrgentDispatch::query()->count())->toBe(9)
        ->and(UrgentDispatch::query()->whereNull('answer')->count())->toBe(0)
        ->and(UrgentScene::told($this->resident))->toBe(['booking_urgent_unanswered']);

    $this->getJson("/api/v1/urgent/{$this->id}")->assertJsonPath('data.stage', 'unanswered')->assertJsonPath('data.round', 3)->assertJsonPath('data.offers', []);

    // Each craftsman was asked once and told nothing more: they never answered.
    $this->plumbers->each(function (Provider $plumber): void {
        expect(UrgentScene::told($plumber->user))->toBe(['urgent_asked']);
    });

    // Run again, nothing changes.
    expect(UrgentScene::advance($this->id))->toBe(UrgentStep::Hold)
        ->and($this->resident->notifications()->count())->toBe(1);
});

it('asks the next round at once when everyone asked said no', function (): void {
    $this->travel(20)->seconds();
    urgentAnswer($this->plumbers[0], $this->id, 'decline')->assertOk();
    urgentAnswer($this->plumbers[1], $this->id, 'decline')->assertOk();

    expect(UrgentDispatch::query()->where('round', 2)->exists())->toBeFalse();

    urgentAnswer($this->plumbers[2], $this->id, 'decline')->assertOk();

    expect(UrgentScene::asked($this->id, 2))->toBe($this->plumbers->slice(3, 3)->pluck('id')->all())
        ->and(UrgentDispatch::query()->where('round', 2)->min('notified_at'))->toBe('2026-12-13 20:00:20');
});

it('asks nobody else once an offer is in: the resident chooses', function (): void {
    urgentAnswer($this->plumbers[1], $this->id, 'offer', ['eta_minutes' => 30])->assertOk();

    $this->travel(180)->seconds();

    expect(UrgentScene::advance($this->id))->toBe(UrgentStep::Hold)
        ->and(UrgentDispatch::query()->where('round', 2)->exists())->toBeFalse()
        // The two who did not answer are out; the offer stands.
        ->and(UrgentDispatch::query()->where('answer', UrgentAnswer::Timeout)->count())->toBe(2)
        ->and(Booking::query()->findOrFail($this->id)->status)->toBe(BookingStatus::Requested);
});

it('gives up with fewer rounds when nobody is left to ask', function (): void {
    $this->plumbers->slice(3)->each(fn (Provider $plumber) => $plumber->forceFill(['is_available' => false])->save());

    $this->travel(180)->seconds();

    expect(UrgentScene::advance($this->id))->toBe(UrgentStep::GiveUp)
        ->and(Booking::query()->findOrFail($this->id)->status)->toBe(BookingStatus::Declined)
        ->and(UrgentDispatch::query()->max('round'))->toBe(1);
});

it('closes a request the resident chose nobody for after 30 minutes, and tells whoever offered', function (): void {
    urgentAnswer($this->plumbers[0], $this->id, 'offer', ['eta_minutes' => 30])->assertOk();

    $this->travel(29)->minutes();
    $this->travel(59)->seconds();
    SweepUrgent::dispatchSync();
    expect(Booking::query()->findOrFail($this->id)->status)->toBe(BookingStatus::Requested);

    $this->travel(1)->seconds();
    SweepUrgent::dispatchSync();

    expect(Booking::query()->findOrFail($this->id)->status)->toBe(BookingStatus::Declined)
        ->and(UrgentScene::told($this->plumbers[0]->user))->toBe(['urgent_asked', 'urgent_withdrawn'])
        ->and(UrgentScene::told($this->plumbers[1]->user))->toBe(['urgent_asked'])
        ->and(UrgentScene::told($this->resident))->toBe(['booking_urgent_unanswered', 'urgent_offered']);

    $this->postJson("/api/v1/urgent/{$this->id}/accept/{$this->plumbers[0]->id}")->assertConflict()->assertJsonPath('code', 'urgent_closed');
});

it('asks nobody twice however often the dispatch runs', function (): void {
    foreach (range(1, 3) as $again) {
        DispatchUrgent::dispatchSync($this->id);
    }

    expect(UrgentDispatch::query()->count())->toBe(3);

    $this->travel(180)->seconds();
    foreach (range(1, 3) as $again) {
        DispatchUrgent::dispatchSync($this->id);
    }

    expect(UrgentDispatch::query()->count())->toBe(6)
        ->and(UrgentDispatch::query()->where('round', 2)->count())->toBe(3);

    $this->plumbers->take(6)->each(function (Provider $plumber): void {
        expect($plumber->user->notifications()->count())->toBe(1);
    });
});

it('queues the closing of each round for the moment its window ends', function (): void {
    Queue::fake();
    $this->postJson("/api/v1/bookings/{$this->id}/cancel")->assertOk();

    $id = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');
    Queue::assertPushed(DispatchUrgent::class, fn (DispatchUrgent $job): bool => $job->bookingId === $id && $job->delay === null);

    UrgentScene::advance($id);
    Queue::assertPushed(DispatchUrgent::class, fn (DispatchUrgent $job): bool => $job->bookingId === $id
        && $job->delay instanceof DateTimeInterface
        && $job->delay->format('H:i:s') === '20:03:00');
});

it('reads the window, the rounds and their size from the settings', function (): void {
    $this->postJson("/api/v1/bookings/{$this->id}/cancel")->assertOk();
    $settings = resolve(UrgentSettings::class);
    $settings->offer_window_seconds = 60;
    $settings->providers_per_round = 2;
    $settings->max_rounds = 2;
    $settings->save();

    $id = $this->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->assertJsonPath('data.max_rounds', 2)->json('data.id');

    expect(UrgentScene::asked($id, 1))->toHaveCount(2);

    $this->travel(60)->seconds();
    urgentAnswer($this->plumbers[0], $id, 'offer', ['eta_minutes' => 20])->assertConflict()->assertJsonPath('code', 'urgent_window_closed');
    expect(UrgentScene::advance($id))->toBe(UrgentStep::AskNext)
        ->and(UrgentScene::asked($id, 2))->toHaveCount(2);

    $this->travel(60)->seconds();
    expect(UrgentScene::advance($id))->toBe(UrgentStep::GiveUp);
});

it('tells a craftsman who missed the window that the job was taken, and leaves alone the one who said no', function (): void {
    [$chosen, $refused, $late] = [$this->plumbers[0], $this->plumbers[1], $this->plumbers[2]];
    urgentAnswer($chosen, $this->id, 'offer', ['eta_minutes' => 20])->assertOk();
    urgentAnswer($refused, $this->id, 'decline')->assertOk();

    $this->travel(180)->seconds();
    expect(UrgentScene::advance($this->id))->toBe(UrgentStep::Hold)
        ->and(UrgentDispatch::query()->where('provider_id', $late->id)->sole()->answer)->toBe(UrgentAnswer::Timeout);

    $this->postJson("/api/v1/urgent/{$this->id}/accept/{$chosen->id}")->assertOk();

    expect(UrgentScene::told($late->user))->toBe(['urgent_asked', 'urgent_taken'])
        ->and(UrgentScene::told($refused->user))->toBe(['urgent_asked']);
});

it('makes the chosen craftsman the booking\'s other side, confirmed, at the offer\'s time and price', function (): void {
    [$chosen, $other, $silent] = [$this->plumbers[1], $this->plumbers[0], $this->plumbers[2]];
    urgentAnswer($other, $this->id, 'offer', ['eta_minutes' => 40, 'price' => '250'])->assertOk();
    $this->travel(60)->seconds();
    urgentAnswer($chosen, $this->id, 'offer', ['eta_minutes' => 25, 'price' => '300'])->assertOk();

    // The soonest to arrive first.
    $this->getJson("/api/v1/urgent/{$this->id}")->assertJsonPath('data.offers.0.provider.id', $chosen->id)->assertJsonPath('data.offers.1.provider.id', $other->id);

    $this->travel(30)->seconds();
    $this->postJson("/api/v1/urgent/{$this->id}/accept/{$chosen->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $this->id)
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.is_urgent', true)
        ->assertJsonPath('data.role', 'resident')
        ->assertJsonPath('data.subject', ['type' => 'provider', 'id' => $chosen->id, 'title' => $chosen->display_name])
        ->assertJsonPath('data.counterpart.id', $chosen->user_id)
        ->assertJsonPath('data.estimated_price', ['amount' => '300.00', 'currency' => 'EGP'])
        // Accepted at 20:01:30, to arrive in 25 minutes.
        ->assertJsonPath('data.scheduled_at', '2026-12-13T20:26:30Z')
        ->assertJsonPath('data.timeline.1.to_status', 'confirmed')
        ->assertJsonPath('data.timeline.1.by', 'counterpart');

    $booking = Booking::query()->findOrFail($this->id);

    expect($booking->bookable_id)->toBe($chosen->id)
        ->and($booking->counterpart_id)->toBe($chosen->user_id)
        ->and($booking->isUnassignedUrgent())->toBeFalse()
        ->and(UrgentDispatch::query()->where('provider_id', $chosen->id)->sole()->accepted_at?->toIso8601ZuluString())->toBe('2026-12-13T20:01:30Z')
        ->and(UrgentDispatch::query()->where('provider_id', $other->id)->sole()->accepted_at)->toBeNull()
        ->and(UrgentDispatch::query()->where('provider_id', $silent->id)->sole()->answer)->toBe(UrgentAnswer::Timeout)
        // The chosen one, the one who offered and the one who could still answer are each told.
        ->and(UrgentScene::told($chosen->user))->toBe(['urgent_accepted', 'urgent_asked'])
        ->and(UrgentScene::told($other->user))->toBe(['urgent_asked', 'urgent_taken'])
        ->and(UrgentScene::told($silent->user))->toBe(['urgent_asked', 'urgent_taken']);

    $accepted = $chosen->user->notifications()->get()->firstWhere('data.type', 'urgent_accepted');
    expect($accepted?->data['route'])->toBe("/bookings/{$this->id}");

    $this->getJson("/api/v1/urgent/{$this->id}")->assertJsonPath('data.stage', 'accepted')->assertJsonPath('data.accepted_provider_id', $chosen->id)->assertJsonPath('data.allowed_actions', []);

    // No more rounds, whatever the clock says.
    $this->travel(600)->seconds();
    SweepUrgent::dispatchSync();
    expect(UrgentDispatch::query()->count())->toBe(3)
        ->and($booking->refresh()->status)->toBe(BookingStatus::Confirmed);

    // The others find it taken, and it left their list.
    urgentAnswer($silent, $this->id, 'offer', ['eta_minutes' => 20])->assertConflict()->assertJsonPath('code', 'urgent_closed');
    $this->actingAs($other->user, 'sanctum')->getJson('/api/v1/me/provider/urgent')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/bookings/{$this->id}")->assertNotFound();
});

it('goes on as an ordinary visit: on the way, started, completed, reviewed', function (): void {
    $chosen = $this->plumbers[0];
    urgentAnswer($chosen, $this->id, 'offer', ['eta_minutes' => 20])->assertOk();
    $this->postJson("/api/v1/urgent/{$this->id}/accept/{$chosen->id}")->assertOk()->assertJsonPath('data.estimated_price', null);

    $this->actingAs($chosen->user, 'sanctum');
    // The chosen craftsman now reads who asks and exactly where.
    $this->getJson("/api/v1/bookings/{$this->id}")
        ->assertOk()
        ->assertJsonPath('data.role', 'counterpart')
        ->assertJsonPath('data.resident.id', $this->resident->id)
        ->assertJsonPath('data.address', ['note' => 'عمارة 12، الدور التالت، شقة 5', 'location' => ['lat' => 30.3705, 'lng' => 30.5085, 'exact' => true]]);
    $this->getJson('/api/v1/me/bookings/incoming')->assertJsonPath('data.0.id', $this->id);

    foreach (['on-the-way' => 'on_the_way', 'start' => 'in_progress', 'complete' => 'completed'] as $move => $status) {
        $this->postJson("/api/v1/bookings/{$this->id}/{$move}")->assertOk()->assertJsonPath('data.status', $status);
    }

    expect($chosen->refresh()->jobs_done)->toBe(1);

    $this->actingAs($this->resident, 'sanctum')
        ->postJson("/api/v1/bookings/{$this->id}/review", ['rating' => 5, 'body' => 'جه في ميعاده وخلّص الشغل بسرعة.'])
        ->assertCreated();
});

it('lets one of two choices at once win', function (): void {
    urgentAnswer($this->plumbers[0], $this->id, 'offer', ['eta_minutes' => 20])->assertOk();
    urgentAnswer($this->plumbers[1], $this->id, 'offer', ['eta_minutes' => 30])->assertOk();

    // Both read the request as open; each then takes the row lock and reads it again.
    $stale = Booking::query()->findOrFail($this->id);
    $alsoStale = Booking::query()->findOrFail($this->id);

    resolve(AcceptUrgentOffer::class)->handle($this->resident, $stale, $this->plumbers[0]);

    expect(fn () => resolve(AcceptUrgentOffer::class)->handle($this->resident, $alsoStale, $this->plumbers[1]))->toThrow(UrgentClosed::class);

    $booking = Booking::query()->findOrFail($this->id);

    expect($booking->bookable_id)->toBe($this->plumbers[0]->id)
        ->and(UrgentDispatch::query()->whereNotNull('accepted_at')->count())->toBe(1)
        ->and($booking->timeline()->count())->toBe(2);

    $this->postJson("/api/v1/urgent/{$this->id}/accept/{$this->plumbers[1]->id}")->assertConflict()->assertJsonPath('code', 'urgent_closed');
});

it('accepts only an offer that is there', function (): void {
    urgentAnswer($this->plumbers[0], $this->id, 'decline')->assertOk();

    // Declined, asked but silent, never asked, and no craftsman at all.
    foreach ([$this->plumbers[0]->id, $this->plumbers[1]->id, $this->plumbers[5]->id, (string) str()->uuid7()] as $providerId) {
        $this->postJson("/api/v1/urgent/{$this->id}/accept/{$providerId}")->assertNotFound();
    }

    // An offer of a craftsman who blocked the resident since, or whose account is gone.
    urgentAnswer($this->plumbers[1], $this->id, 'offer', ['eta_minutes' => 20])->assertOk();
    urgentAnswer($this->plumbers[2], $this->id, 'offer', ['eta_minutes' => 20])->assertOk();
    UserBlock::factory()->between($this->plumbers[1]->user, $this->resident)->create();
    $this->plumbers[2]->user->forceFill(['status' => 'suspended', 'suspended_at' => now()])->save();

    $this->postJson("/api/v1/urgent/{$this->id}/accept/{$this->plumbers[1]->id}")->assertNotFound();
    $this->postJson("/api/v1/urgent/{$this->id}/accept/{$this->plumbers[2]->id}")->assertNotFound();

    expect(Booking::query()->findOrFail($this->id)->status)->toBe(BookingStatus::Requested);
});

it('counts a craftsman who stops being available mid-round as a no, and keeps an offer already made', function (): void {
    [$leaves, $offered, $declines] = [$this->plumbers[0], $this->plumbers[1], $this->plumbers[2]];
    urgentAnswer($offered, $this->id, 'offer', ['eta_minutes' => 20])->assertOk();

    $this->actingAs($leaves->user, 'sanctum')->putJson('/api/v1/me/provider/availability', ['available' => false])->assertOk();
    $this->actingAs($offered->user, 'sanctum')->putJson('/api/v1/me/provider/availability', ['available' => false])->assertOk();

    expect(UrgentDispatch::query()->where('provider_id', $leaves->id)->sole()->answer)->toBe(UrgentAnswer::Decline)
        ->and(UrgentDispatch::query()->where('provider_id', $offered->id)->sole()->answer)->toBe(UrgentAnswer::Offer);

    urgentAnswer($leaves, $this->id, 'offer', ['eta_minutes' => 20])->assertConflict()->assertJsonPath('code', 'urgent_already_answered');

    // The offer stands, so nobody else is asked.
    urgentAnswer($declines, $this->id, 'decline')->assertOk();
    expect(UrgentDispatch::query()->where('round', 2)->exists())->toBeFalse();

    $this->postJson("/api/v1/urgent/{$this->id}/accept/{$offered->id}")->assertOk()->assertJsonPath('data.status', 'confirmed');
});

it('moves the round on when the last craftsman it waited for stops being available', function (): void {
    urgentAnswer($this->plumbers[0], $this->id, 'decline')->assertOk();
    urgentAnswer($this->plumbers[1], $this->id, 'decline')->assertOk();

    $this->actingAs($this->plumbers[2]->user, 'sanctum')->postJson('/api/v1/me/provider/pause')->assertOk();

    expect(UrgentDispatch::query()->where('provider_id', $this->plumbers[2]->id)->sole()->answer)->toBe(UrgentAnswer::Decline)
        ->and(UrgentScene::asked($this->id, 2))->toBe($this->plumbers->slice(3, 3)->pluck('id')->all());
});

it('keeps a craftsman\'s record with urgent requests', function (): void {
    $plumber = $this->plumbers[0];

    $this->actingAs($plumber->user, 'sanctum')->getJson('/api/v1/me/provider/urgent-stats')
        ->assertOk()
        ->assertExactJson(['data' => ['received' => 1, 'answered' => 0, 'offered' => 0, 'accepted' => 0, 'average_answer_seconds' => null]]);

    // Answers the first after 40 seconds and is chosen; declines a second after 80; misses a third.
    $this->travel(40)->seconds();
    urgentAnswer($plumber, $this->id, 'offer', ['eta_minutes' => 20])->assertOk();
    $this->postJson("/api/v1/urgent/{$this->id}/accept/{$plumber->id}")->assertOk();

    $second = User::factory()->withPhone()->create();
    $secondId = $this->actingAs($second, 'sanctum')->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');
    $this->travel(80)->seconds();
    urgentAnswer($plumber, $secondId, 'decline')->assertOk();

    $third = User::factory()->withPhone()->create();
    $thirdId = $this->actingAs($third, 'sanctum')->postJson('/api/v1/urgent', UrgentScene::request($this->plumbing))->assertCreated()->json('data.id');
    $this->travel(180)->seconds();
    UrgentScene::advance($thirdId);

    $this->actingAs($plumber->user, 'sanctum')->getJson('/api/v1/me/provider/urgent-stats')
        ->assertOk()
        ->assertExactJson(['data' => ['received' => 3, 'answered' => 2, 'offered' => 1, 'accepted' => 1, 'average_answer_seconds' => 60]]);

    // Another craftsman's record is their own.
    $this->actingAs($this->plumbers[8]->user, 'sanctum')->getJson('/api/v1/me/provider/urgent-stats')->assertJsonPath('data.received', 0);
});
