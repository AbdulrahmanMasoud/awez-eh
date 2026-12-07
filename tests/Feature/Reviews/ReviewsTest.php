<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Actions\DecideReports;
use App\Domains\Moderation\Enums\ReportDecision;
use App\Domains\Moderation\Models\Report;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Reviews\Actions\HideReview;
use App\Domains\Reviews\Actions\RestoreReview;
use App\Domains\Reviews\Events\ReviewAnswered;
use App\Domains\Reviews\Events\ReviewWritten;
use App\Domains\Reviews\Models\Review;
use App\Domains\Reviews\Settings\ReviewsSettings;
use App\Domains\Services\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
    $this->craftsman = Provider::factory()->published()->create(['rating_sum' => 8, 'rating_count' => 2]);
    $this->resident = User::factory()->withPhone()->create(['name' => 'منى إبراهيم السيد']);
    $this->visit = Booking::factory()->of($this->craftsman)->for($this->resident, 'resident')->inStatus(BookingStatus::Completed)->create([
        'scheduled_at' => '2026-12-09 13:00:00',
        'completed_at' => '2026-12-09 15:00:00',
    ]);
});

function reviewOf(Booking $booking, int $rating = 5, array $attributes = []): Review
{
    return Review::factory()->for($booking)->create([
        'reviewer_id' => $booking->resident_id,
        'reviewable_type' => $booking->bookable_type,
        'reviewable_id' => $booking->bookable_id,
        'rating' => $rating,
        ...$attributes,
    ]);
}

it('lets the resident of a completed visit review it, and moves the craftsman\'s stars with it', function (): void {
    Event::fake([ReviewWritten::class]);

    $response = $this->actingAs($this->resident, 'sanctum')
        ->postJson("/api/v1/bookings/{$this->visit->id}/review", ['rating' => 4, 'comment' => '  شغل نضيف وفي الميعاد.  '])
        ->assertCreated()
        ->assertJsonPath('data.rating', 4)
        ->assertJsonPath('data.comment', 'شغل نضيف وفي الميعاد.')
        ->assertJsonPath('data.provider_id', $this->craftsman->id)
        ->assertJsonPath('data.reviewer', ['name' => 'منى إ.'])
        ->assertJsonPath('data.reply', null)
        ->assertJsonPath('data.edited', false)
        ->assertJsonPath('data.is_hidden', false)
        ->assertJsonPath('data.can_edit', true);

    $review = Review::query()->sole();

    expect($response->json('data.id'))->toBe($review->id)
        ->and($review->booking_id)->toBe($this->visit->id)
        ->and($review->reviewer_id)->toBe($this->resident->id)
        ->and($review->reviewable->is($this->craftsman))->toBeTrue()
        ->and($this->craftsman->refresh()->rating_sum)->toBe(12)
        ->and($this->craftsman->rating_count)->toBe(3);

    Event::assertDispatched(ReviewWritten::class, fn (ReviewWritten $event): bool => $event->reviewId === $review->id);

    $this->getJson("/api/v1/providers/{$this->craftsman->id}")->assertJsonPath('data.rating', ['average' => '4.0', 'count' => 3]);
    $this->getJson("/api/v1/bookings/{$this->visit->id}")
        ->assertJsonPath('data.review', ['id' => $review->id, 'rating' => 4])
        ->assertJsonPath('data.can_review', false);
});

it('takes a rating alone, and says on the booking that it can be reviewed', function (): void {
    $this->actingAs($this->resident, 'sanctum');

    $this->getJson("/api/v1/bookings/{$this->visit->id}")->assertJsonPath('data.review', null)->assertJsonPath('data.can_review', true);
    $this->postJson("/api/v1/bookings/{$this->visit->id}/review", ['rating' => 1])->assertCreated()->assertJsonPath('data.comment', null);
});

it('takes one review per booking', function (): void {
    $this->actingAs($this->resident, 'sanctum');

    $this->postJson("/api/v1/bookings/{$this->visit->id}/review", ['rating' => 5])->assertCreated();
    $this->postJson("/api/v1/bookings/{$this->visit->id}/review", ['rating' => 1])->assertConflict()->assertJsonPath('code', 'already_reviewed');

    expect(Review::query()->count())->toBe(1)
        ->and($this->craftsman->refresh()->rating_sum)->toBe(13)
        ->and($this->craftsman->rating_count)->toBe(3);
});

it('reviews only a completed visit of a craftsman', function (Closure $make): void {
    $booking = $make($this->resident);

    $this->actingAs($this->resident, 'sanctum')
        ->postJson("/api/v1/bookings/{$booking->id}/review", ['rating' => 5])
        ->assertConflict()
        ->assertJsonPath('code', 'not_reviewable');

    expect(Review::query()->count())->toBe(0);
})->with([
    'a visit still confirmed' => fn (User $resident): Booking => Booking::factory()->for($resident, 'resident')->inStatus(BookingStatus::Confirmed)->create(),
    'a visit in progress' => fn (User $resident): Booking => Booking::factory()->for($resident, 'resident')->inStatus(BookingStatus::InProgress)->create(),
    'a cancelled visit' => fn (User $resident): Booking => Booking::factory()->for($resident, 'resident')->inStatus(BookingStatus::CancelledByResident)->create(),
    'a completed viewing' => fn (User $resident): Booking => Booking::factory()->of(Property::factory()->published()->create())->for($resident, 'resident')->inStatus(BookingStatus::Completed)->create(),
]);

it('is for the booking\'s resident only: the craftsman gets 409 and anyone else 404', function (): void {
    $this->actingAs($this->craftsman->user, 'sanctum')
        ->postJson("/api/v1/bookings/{$this->visit->id}/review", ['rating' => 5])
        ->assertConflict()->assertJsonPath('code', 'not_reviewable');

    $this->actingAs(User::factory()->withPhone()->create(), 'sanctum')
        ->postJson("/api/v1/bookings/{$this->visit->id}/review", ['rating' => 5])
        ->assertNotFound();

    expect(Review::query()->count())->toBe(0);
});

it('needs a sign-in', function (): void {
    $this->postJson("/api/v1/bookings/{$this->visit->id}/review", ['rating' => 5])->assertUnauthorized();
});

it('closes the review after the settings\' days from completion, to the second', function (): void {
    ReviewsSettings::fake(['review_within_days' => 14]);
    $this->actingAs($this->resident, 'sanctum');

    $this->travelTo(CarbonImmutable::parse('2026-12-23 15:00:01', 'UTC'));
    $this->postJson("/api/v1/bookings/{$this->visit->id}/review", ['rating' => 5])->assertConflict()->assertJsonPath('code', 'review_window_closed');

    $this->travelTo(CarbonImmutable::parse('2026-12-23 15:00:00', 'UTC'));
    $this->postJson("/api/v1/bookings/{$this->visit->id}/review", ['rating' => 5])->assertCreated();
});

it('refuses a bad rating, a long comment and a comment with a number or a link', function (array $body, string $field): void {
    $this->actingAs($this->resident, 'sanctum')
        ->postJson("/api/v1/bookings/{$this->visit->id}/review", $body)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with([
    'no rating' => [['comment' => 'كويس'], 'rating'],
    'zero' => [['rating' => 0], 'rating'],
    'six' => [['rating' => 6], 'rating'],
    'half a star' => [['rating' => 4.5], 'rating'],
    'a comment too long' => [['rating' => 5, 'comment' => str_repeat('ا', 1001)], 'comment'],
    'a phone number' => [['rating' => 5, 'comment' => 'كلموني على 01012345678'], 'comment'],
    'a link' => [['rating' => 5, 'comment' => 'شوفوا www.example.com'], 'comment'],
]);

it('lets the reviewer edit within the settings\' hours, and the stars follow by the difference', function (): void {
    $review = reviewOf($this->visit, 5, ['created_at' => '2026-12-10 10:00:00']);
    $this->craftsman->forceFill(['rating_sum' => 13, 'rating_count' => 3])->save();

    $this->actingAs($this->resident, 'sanctum')
        ->patchJson("/api/v1/reviews/{$review->id}", ['rating' => 2, 'comment' => 'رجع التسريب تاني يوم.'])
        ->assertOk()
        ->assertJsonPath('data.rating', 2)
        ->assertJsonPath('data.comment', 'رجع التسريب تاني يوم.')
        ->assertJsonPath('data.edited', true);

    expect($this->craftsman->refresh()->rating_sum)->toBe(10)
        ->and($this->craftsman->rating_count)->toBe(3)
        ->and($review->refresh()->edited_at)->not->toBeNull();

    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:01', 'UTC'));
    $this->patchJson("/api/v1/reviews/{$review->id}", ['rating' => 5])->assertConflict()->assertJsonPath('code', 'review_edit_closed');
    $this->getJson("/api/v1/providers/{$this->craftsman->id}/reviews")->assertJsonPath('data.0.can_edit', false);

    expect($this->craftsman->refresh()->rating_sum)->toBe(10);
});

it('does not mark a review as edited when nothing changed', function (): void {
    $review = reviewOf($this->visit, 5, ['comment' => 'تمام']);

    $this->actingAs($this->resident, 'sanctum')
        ->patchJson("/api/v1/reviews/{$review->id}", ['rating' => 5, 'comment' => 'تمام'])
        ->assertOk()
        ->assertJsonPath('data.edited', false);
});

it('lets nobody but its writer edit a review', function (): void {
    $review = reviewOf($this->visit);

    foreach ([$this->craftsman->user, User::factory()->withPhone()->create()] as $other) {
        $this->actingAs($other, 'sanctum')->patchJson("/api/v1/reviews/{$review->id}", ['rating' => 1])->assertNotFound();
    }

    expect($review->refresh()->rating)->toBe(5);
});

it('lets the craftsman answer once, and nobody else', function (): void {
    Event::fake([ReviewAnswered::class]);
    $review = reviewOf($this->visit);

    $this->actingAs($this->resident, 'sanctum')->postJson("/api/v1/reviews/{$review->id}/reply", ['reply' => 'شكرًا'])->assertNotFound();
    $this->actingAs(Provider::factory()->published()->create()->user, 'sanctum')->postJson("/api/v1/reviews/{$review->id}/reply", ['reply' => 'شكرًا'])->assertNotFound();

    $this->actingAs($this->craftsman->user, 'sanctum');
    $this->getJson("/api/v1/providers/{$this->craftsman->id}/reviews")->assertJsonPath('data.0.can_reply', true);

    $this->postJson("/api/v1/reviews/{$review->id}/reply", ['reply' => '  شكرًا لحضرتك.  '])
        ->assertOk()
        ->assertJsonPath('data.reply.body', 'شكرًا لحضرتك.')
        ->assertJsonPath('data.reply.at', '2026-12-10T12:00:00Z')
        ->assertJsonPath('data.can_reply', false)
        ->assertJsonMissingPath('data.can_edit');

    $this->postJson("/api/v1/reviews/{$review->id}/reply", ['reply' => 'رد تاني'])->assertConflict()->assertJsonPath('code', 'review_already_answered');

    expect($review->refresh()->reply)->toBe('شكرًا لحضرتك.');
    Event::assertDispatchedTimes(ReviewAnswered::class, 1);
});

it('refuses an answer that is empty, one letter, or holds a number', function (mixed $reply): void {
    $review = reviewOf($this->visit);

    $this->actingAs($this->craftsman->user, 'sanctum')
        ->postJson("/api/v1/reviews/{$review->id}/reply", ['reply' => $reply])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reply']);
})->with([[''], ['ش'], ['كلمني 01012345678']]);

it('lists a craftsman\'s reviews to everyone, newest first, in pages, without the hidden ones or anyone\'s id', function (): void {
    $older = reviewOf($this->visit, 3, ['created_at' => '2026-12-09 16:00:00', 'comment' => 'كويس']);
    $second = Booking::factory()->of($this->craftsman)->inStatus(BookingStatus::Completed)->create();
    $newer = reviewOf($second, 5, ['created_at' => '2026-12-10 09:00:00', 'reply' => 'شكرًا', 'replied_at' => '2026-12-10 10:00:00']);
    $hidden = reviewOf(Booking::factory()->of($this->craftsman)->inStatus(BookingStatus::Completed)->create(), 1, ['is_hidden' => true, 'hidden_at' => now()]);
    reviewOf(Booking::factory()->inStatus(BookingStatus::Completed)->create());

    $response = $this->getJson("/api/v1/providers/{$this->craftsman->id}/reviews")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $newer->id)
        ->assertJsonPath('data.0.reply', ['body' => 'شكرًا', 'at' => '2026-12-10T10:00:00Z'])
        ->assertJsonPath('data.1.id', $older->id)
        ->assertJsonPath('data.1.reviewer', ['name' => 'منى إ.'])
        ->assertJsonMissingPath('data.0.is_hidden')
        ->assertJsonMissingPath('data.0.can_edit')
        ->assertJsonMissingPath('data.0.can_reply')
        ->assertJsonStructure(['meta' => ['next_cursor']]);

    expect($response->getContent())
        ->not->toContain($this->resident->id)
        ->not->toContain($second->resident_id)
        ->not->toContain('إبراهيم')
        ->not->toContain($hidden->id);
});

it('does not list the reviews of a craftsman who is not published', function (): void {
    $pending = Provider::factory()->create();

    $this->getJson("/api/v1/providers/{$pending->id}/reviews")->assertNotFound();
});

it('reads a page of reviews in a fixed number of queries', function (): void {
    foreach (range(1, 12) as $ignored) {
        reviewOf(Booking::factory()->of($this->craftsman)->inStatus(BookingStatus::Completed)->create());
    }

    $this->getJson("/api/v1/providers/{$this->craftsman->id}/reviews")->assertOk();
    $this->expectsDatabaseQueryCount(4);
    $this->getJson("/api/v1/providers/{$this->craftsman->id}/reviews")->assertOk()->assertJsonCount(12, 'data');
});

it('takes a hidden review out of the stars and the list, and brings it back on restore, each once', function (): void {
    $review = reviewOf($this->visit, 2);
    $this->craftsman->forceFill(['rating_sum' => 10, 'rating_count' => 3])->save();
    $moderator = User::factory()->admin(AdminRole::Moderator)->create();

    resolve(HideReview::class)->handle($review, $moderator, 'شتيمة');
    resolve(HideReview::class)->handle($review, $moderator, 'شتيمة');

    expect($this->craftsman->refresh()->rating_sum)->toBe(8)
        ->and($this->craftsman->rating_count)->toBe(2)
        ->and($review->refresh()->is_hidden)->toBeTrue()
        ->and($review->hidden_by)->toBe($moderator->id)
        ->and(Activity::query()->where('event', 'review_hidden')->count())->toBe(1)
        ->and(Activity::query()->where('event', 'review_hidden')->sole()->properties->get('reason'))->toBe('شتيمة');

    $this->getJson("/api/v1/providers/{$this->craftsman->id}/reviews")->assertJsonCount(0, 'data');
    // Its writer still reads it, marked.
    $this->actingAs($this->resident, 'sanctum')->patchJson("/api/v1/reviews/{$review->id}", ['rating' => 3])->assertOk()->assertJsonPath('data.is_hidden', true);
    // Edited while hidden: the stars do not move until it is back.
    expect($this->craftsman->refresh()->rating_sum)->toBe(8);
    // And the craftsman cannot answer what does not show.
    $this->actingAs($this->craftsman->user, 'sanctum')->postJson("/api/v1/reviews/{$review->id}/reply", ['reply' => 'مش صح'])->assertNotFound();

    resolve(RestoreReview::class)->handle($review, $moderator);
    resolve(RestoreReview::class)->handle($review, $moderator);

    expect($this->craftsman->refresh()->rating_sum)->toBe(11)
        ->and($this->craftsman->rating_count)->toBe(3)
        ->and($review->refresh()->is_hidden)->toBeFalse()
        ->and($review->hidden_by)->toBeNull()
        ->and(Activity::query()->where('event', 'review_restored')->count())->toBe(1);
});

it('lets a resident report a review, and a moderator\'s decision hide it', function (): void {
    $review = reviewOf($this->visit, 1, ['comment' => 'كلام وحش']);
    $this->craftsman->forceFill(['rating_sum' => 9, 'rating_count' => 3])->save();
    $reporter = User::factory()->withPhone()->create();

    // Its own writer cannot report it.
    $this->actingAs($this->resident, 'sanctum')
        ->postJson('/api/v1/reports', ['type' => 'review', 'id' => $review->id, 'reason' => 'offensive'])
        ->assertNotFound();

    $this->actingAs($reporter, 'sanctum')
        ->postJson('/api/v1/reports', ['type' => 'review', 'id' => $review->id, 'reason' => 'offensive'])
        ->assertCreated();

    // Reports alone never hide a review.
    expect($review->refresh()->is_hidden)->toBeFalse();

    resolve(DecideReports::class)->handle(Report::query()->sole(), User::factory()->admin(AdminRole::Moderator)->create(), ReportDecision::Act, 'كلام مسيء');

    expect($review->refresh()->is_hidden)->toBeTrue()
        ->and($this->craftsman->refresh()->rating_sum)->toBe(8)
        ->and($this->craftsman->rating_count)->toBe(2);

    // A hidden review is not there to report.
    $this->actingAs(User::factory()->withPhone()->create(), 'sanctum')
        ->postJson('/api/v1/reports', ['type' => 'review', 'id' => $review->id, 'reason' => 'offensive'])
        ->assertNotFound();
});
