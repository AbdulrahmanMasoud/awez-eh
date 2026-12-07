<?php

declare(strict_types=1);

use App\Domains\Bookings\Actions\DeclineUnansweredBookings;
use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\BookingEvent;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Reviews\Settings\ReviewsSettings;
use App\Domains\Services\Actions\RefreshProviderBadges;
use App\Domains\Services\Enums\ProviderBadge;
use App\Domains\Services\Jobs\RefreshBadges;
use App\Domains\Services\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
    ReviewsSettings::fake([
        'quick_reply_minutes' => 30, 'quick_reply_sample' => 20, 'quick_reply_min_answers' => 5,
        'many_jobs_min' => 20, 'top_rated_min_tenths' => 45, 'top_rated_min_reviews' => 10,
    ]);
    $this->craftsman = Provider::factory()->published()->create();
});

/** A booking of the craftsman asked for at a time and answered so many seconds later (or never). */
function answeredBooking(Provider $craftsman, string $askedAt, ?int $afterSeconds, BookingStatus $answer = BookingStatus::Confirmed, BookingActor $by = BookingActor::Counterpart): Booking
{
    $asked = CarbonImmutable::parse($askedAt, 'UTC');
    $booking = Booking::factory()->of($craftsman)->create(['created_at' => $asked, 'status' => $afterSeconds === null ? BookingStatus::Requested : $answer]);
    BookingEvent::factory()->for($booking)->create(['from_status' => null, 'to_status' => BookingStatus::Requested, 'actor_role' => BookingActor::Resident, 'created_at' => $asked]);

    if ($afterSeconds !== null) {
        BookingEvent::factory()->for($booking)->create(['from_status' => BookingStatus::Requested, 'to_status' => $answer, 'actor_role' => $by, 'created_at' => $asked->addSeconds($afterSeconds)]);
    }

    return $booking;
}

it('gives "quick reply" from the median time to answer the latest bookings', function (): void {
    foreach ([60, 120, 600, 7200, 9000] as $index => $seconds) {
        answeredBooking($this->craftsman, "2026-12-0{$index} 10:00:00", $seconds);
    }
    // Not answered yet, and one of another craftsman: neither counts.
    answeredBooking($this->craftsman, '2026-12-09 10:00:00', null);
    answeredBooking(Provider::factory()->published()->create(), '2026-12-09 10:00:00', 86_400);

    expect(resolve(RefreshProviderBadges::class)->handle($this->craftsman))->toBe([ProviderBadge::QuickReply])
        ->and($this->craftsman->refresh()->badges)->toBe(['quick_reply'])
        ->and($this->craftsman->answer_seconds_median)->toBe(600);
});

it('counts a decline as an answer, and a booking the system declined with its whole wait', function (): void {
    foreach ([60, 60] as $index => $seconds) {
        answeredBooking($this->craftsman, "2026-12-0{$index} 10:00:00", $seconds, BookingStatus::Declined);
    }
    foreach ([86_400, 86_400, 86_400] as $index => $seconds) {
        answeredBooking($this->craftsman, "2026-12-0{$index} 12:00:00", $seconds, BookingStatus::Declined, BookingActor::System);
    }

    expect(resolve(RefreshProviderBadges::class)->handle($this->craftsman))->toBe([])
        ->and($this->craftsman->refresh()->answer_seconds_median)->toBe(86_400);
});

it('measures only the first answer of a booking, and only the latest bookings of the sample', function (): void {
    ReviewsSettings::fake(['quick_reply_minutes' => 30, 'quick_reply_sample' => 5, 'quick_reply_min_answers' => 5, 'many_jobs_min' => 20, 'top_rated_min_tenths' => 45, 'top_rated_min_reviews' => 10]);

    // Old and slow: outside the sample of five.
    foreach (range(1, 4) as $day) {
        answeredBooking($this->craftsman, "2026-11-0{$day} 10:00:00", 50_000);
    }
    $moved = null;
    foreach (range(1, 5) as $day) {
        $moved = answeredBooking($this->craftsman, "2026-12-0{$day} 10:00:00", 300);
    }
    // The resident moved it and it was accepted again a day later: not a slow first answer.
    BookingEvent::factory()->for($moved)->create(['from_status' => BookingStatus::Requested, 'to_status' => BookingStatus::Confirmed, 'actor_role' => BookingActor::Counterpart, 'created_at' => '2026-12-07 10:00:00']);

    expect(resolve(RefreshProviderBadges::class)->handle($this->craftsman))->toBe([ProviderBadge::QuickReply])
        ->and($this->craftsman->refresh()->answer_seconds_median)->toBe(300);
});

it('gives "many jobs" and "top rated" from the counters, and takes them back', function (): void {
    $this->craftsman->forceFill(['jobs_done' => 20, 'rating_sum' => 45, 'rating_count' => 10])->save();

    expect(resolve(RefreshProviderBadges::class)->handle($this->craftsman))->toBe([ProviderBadge::ManyJobs, ProviderBadge::TopRated])
        ->and($this->craftsman->refresh()->badges)->toBe(['many_jobs', 'top_rated']);

    $this->craftsman->forceFill(['rating_sum' => 44])->save();

    expect(resolve(RefreshProviderBadges::class)->handle($this->craftsman))->toBe([ProviderBadge::ManyJobs])
        ->and($this->craftsman->refresh()->badges)->toBe(['many_jobs']);
});

it('writes nothing when nothing changed', function (): void {
    $this->craftsman->forceFill(['jobs_done' => 20])->save();
    resolve(RefreshProviderBadges::class)->handle($this->craftsman);

    DB::enableQueryLog();
    resolve(RefreshProviderBadges::class)->handle($this->craftsman);

    expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_starts_with($query['query'], 'update')))->toBeEmpty();
});

it('refreshes the badge when the craftsman completes the job that earns it', function (): void {
    $this->craftsman->forceFill(['jobs_done' => 19])->save();
    $visit = Booking::factory()->of($this->craftsman)->inStatus(BookingStatus::InProgress)->create();

    $this->actingAs($this->craftsman->user, 'sanctum')->postJson("/api/v1/bookings/{$visit->id}/complete")->assertOk();

    expect($this->craftsman->refresh()->jobs_done)->toBe(20)
        ->and($this->craftsman->badges)->toBe(['many_jobs'])
        ->and($visit->refresh()->completed_at?->toDateTimeString())->toBe('2026-12-10 12:00:00');
});

it('refreshes the time to answer when a booking is confirmed, declined, or declined by the system', function (): void {
    ReviewsSettings::fake(['quick_reply_minutes' => 30, 'quick_reply_sample' => 20, 'quick_reply_min_answers' => 1, 'many_jobs_min' => 20, 'top_rated_min_tenths' => 45, 'top_rated_min_reviews' => 10]);
    $visit = answeredBooking($this->craftsman, '2026-12-10 11:50:00', null);
    $visit->forceFill(['scheduled_at' => '2026-12-12 13:00:00'])->save();

    $this->actingAs($this->craftsman->user, 'sanctum')->postJson("/api/v1/bookings/{$visit->id}/confirm")->assertOk();

    expect($this->craftsman->refresh()->badges)->toBe(['quick_reply'])
        ->and($this->craftsman->answer_seconds_median)->toBe(600);

    // Two more that nobody answers: the system declines them a day later, and the median follows.
    foreach (range(1, 2) as $ignored) {
        answeredBooking($this->craftsman, '2026-12-10 12:00:00', null)->forceFill(['scheduled_at' => '2026-12-20 13:00:00'])->save();
    }
    $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00:01', 'UTC'));
    resolve(DeclineUnansweredBookings::class)->handle();

    expect($this->craftsman->refresh()->badges)->toBe([])
        ->and($this->craftsman->answer_seconds_median)->toBe(86_401);
});

it('refreshes everyone once a day, and a second run changes nothing', function (): void {
    $busy = Provider::factory()->published()->create(['jobs_done' => 25]);
    $archived = Provider::factory()->inStatus(ContentStatus::Archived)->create(['jobs_done' => 25]);

    new RefreshBadges()->handle(resolve(RefreshProviderBadges::class));
    new RefreshBadges()->handle(resolve(RefreshProviderBadges::class));

    expect($busy->refresh()->badges)->toBe(['many_jobs'])
        ->and($this->craftsman->refresh()->badges)->toBe([])
        ->and($archived->refresh()->badges)->toBe([]);
});

it('shows the badges on the profile, verified first, and filters the list by one', function (): void {
    $verified = Provider::factory()->published()->verified()->create(['badges' => ['top_rated']]);
    $fast = Provider::factory()->published()->create(['badges' => ['quick_reply', 'many_jobs']]);

    $this->getJson("/api/v1/providers/{$verified->id}")->assertOk()->assertJsonPath('data.badges', ['verified', 'top_rated']);
    $this->getJson("/api/v1/providers/{$this->craftsman->id}")->assertOk()->assertJsonPath('data.badges', []);

    $ids = fn (string $badge): array => collect($this->getJson("/api/v1/providers?badge={$badge}")->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

    expect($ids('verified'))->toBe([$verified->id])
        ->and($ids('top_rated'))->toBe([$verified->id])
        ->and($ids('quick_reply'))->toBe([$fast->id])
        ->and($ids('many_jobs'))->toBe([$fast->id]);

    $this->getJson('/api/v1/providers?badge=friendly')->assertUnprocessable()->assertJsonValidationErrors(['badge']);
    $this->getJson('/api/v1/providers?q=الأسطى&badge=many_jobs')->assertOk();
});
