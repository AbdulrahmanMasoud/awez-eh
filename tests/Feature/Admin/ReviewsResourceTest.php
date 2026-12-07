<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Moderation\Models\Report;
use App\Domains\Reviews\Models\Review;
use App\Domains\Reviews\Settings\ReviewsSettings;
use App\Domains\Services\Models\Provider;
use App\Filament\Pages\ActivityLog;
use App\Filament\Pages\Reports;
use App\Filament\Pages\ReviewSettings;
use App\Filament\Resources\Providers\Pages\ViewProvider;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\Reviews\ReviewResource;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->withoutVite();
    $this->craftsman = Provider::factory()->published()->create(['display_name' => 'الأسطى حسن السباك', 'rating_sum' => 12, 'rating_count' => 3]);
});

function panelReview(Provider $craftsman, int $rating, array $attributes = []): Review
{
    $booking = Booking::factory()->of($craftsman)->inStatus(BookingStatus::Completed)->create();

    return Review::factory()->for($booking)->create([
        'reviewer_id' => $booking->resident_id,
        'reviewable_type' => $craftsman->getMorphClass(),
        'reviewable_id' => $craftsman->id,
        'rating' => $rating,
        ...$attributes,
    ]);
}

it('opens التقييمات for moderators and super admins only', function (AdminRole $role, bool $allowed): void {
    actingAsAdmin($role);

    $this->get(ReviewResource::getUrl('index'))->assertStatus($allowed ? 200 : 403);
})->with([
    [AdminRole::SuperAdmin, true],
    [AdminRole::Moderator, true],
    [AdminRole::Sales, false],
    [AdminRole::DataEntry, false],
]);

it('lists the reviews with their craftsman, and filters by rating, hidden and reported', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $good = panelReview($this->craftsman, 5, ['comment' => 'شغل ممتاز', 'reply' => 'شكرًا', 'replied_at' => now()]);
    $bad = panelReview($this->craftsman, 1, ['comment' => 'كلام وحش']);
    $hidden = panelReview($this->craftsman, 2, ['is_hidden' => true, 'hidden_at' => now()]);
    Report::factory()->create(['reportable_type' => 'review', 'reportable_id' => $bad->id]);

    Livewire::test(ListReviews::class)
        ->assertCanSeeTableRecords([$good, $bad, $hidden])
        ->assertSee('الأسطى حسن السباك')
        ->assertSee('شغل ممتاز')
        ->assertTableColumnStateSet('open_reports_count', 1, $bad)
        ->assertTableColumnStateSet('open_reports_count', 0, $good)
        ->filterTable('rating', '1')->assertCanSeeTableRecords([$bad])->assertCanNotSeeTableRecords([$good, $hidden])
        ->resetTableFilters()
        ->filterTable('is_hidden')->assertCanSeeTableRecords([$hidden])->assertCanNotSeeTableRecords([$good, $bad])
        ->resetTableFilters()
        ->filterTable('reported')->assertCanSeeTableRecords([$bad])->assertCanNotSeeTableRecords([$good, $hidden]);
});

it('hides a review with a reason and shows it again, the stars following, both logged', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $review = panelReview($this->craftsman, 1, ['comment' => 'كلام وحش']);

    Livewire::test(ListReviews::class)
        ->assertTableActionVisible('hide', $review)
        ->assertTableActionHidden('restore', $review)
        ->callTableAction('hide', $review, ['reason' => ''])
        ->assertHasTableActionErrors(['reason']);

    expect($review->refresh()->is_hidden)->toBeFalse();

    Livewire::test(ListReviews::class)->callTableAction('hide', $review, ['reason' => 'شتيمة للصنايعي'])->assertHasNoTableActionErrors();

    expect($review->refresh()->is_hidden)->toBeTrue()
        ->and($review->hidden_by)->toBe($moderator->id)
        ->and($this->craftsman->refresh()->rating_sum)->toBe(11)
        ->and($this->craftsman->rating_count)->toBe(2);

    Livewire::test(ListReviews::class)
        ->assertTableActionHidden('hide', $review)
        ->callTableAction('restore', $review, ['reason' => 'اتراجع بعد الشكوى'])
        ->assertHasNoTableActionErrors();

    $entries = Activity::query()->with(['causer', 'subject'])->orderBy('id')->get();

    expect($review->refresh()->is_hidden)->toBeFalse()
        ->and($this->craftsman->refresh()->rating_sum)->toBe(12)
        ->and($this->craftsman->rating_count)->toBe(3)
        ->and($entries->pluck('event')->all())->toBe(['review_hidden', 'review_restored'])
        ->and($entries[0]->properties->get('reason'))->toBe('شتيمة للصنايعي')
        ->and($entries[0]->causer?->is($moderator))->toBeTrue()
        ->and($entries[0]->subject?->is($review))->toBeTrue();

    actingAsAdmin();
    Livewire::test(ActivityLog::class)
        ->assertTableColumnFormattedStateSet('event', 'إخفاء تقييم', $entries[0])
        ->assertTableColumnFormattedStateSet('event', 'رجوع تقييم للعرض', $entries[1]);
});

it('hides a reported review from البلاغات', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $review = panelReview($this->craftsman, 1, ['comment' => 'كلام وحش']);
    Report::factory()->create(['reportable_type' => 'review', 'reportable_id' => $review->id]);

    Livewire::test(Reports::class)->assertSee('تقييم')->assertSee('إخفاء التقييم');
});

it('shows the rating, the badges and the latest reviews on the craftsman\'s page', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $this->craftsman->forceFill(['badges' => ['quick_reply', 'top_rated'], 'answer_seconds_median' => 540])->save();
    panelReview($this->craftsman, 5, ['comment' => 'شغل ممتاز وسريع']);
    panelReview($this->craftsman, 1, ['comment' => 'تعليق مخفي', 'is_hidden' => true, 'hidden_at' => now()]);

    Livewire::test(ViewProvider::class, ['record' => $this->craftsman->id])
        ->assertSee('بيرد بسرعة')
        ->assertSee('تقييم عالي')
        ->assertSee('9 دقيقة')
        ->assertSee('شغل ممتاز وسريع')
        ->assertSee('تعليق مخفي');
});

it('edits the review settings on إعدادات التقييمات, logged', function (): void {
    $admin = actingAsAdmin();
    $this->get(ReviewSettings::getUrl())->assertOk();

    Livewire::test(ReviewSettings::class)
        ->assertSchemaStateSet(['review_within_days' => 14, 'edit_within_hours' => 48, 'quick_reply_minutes' => 30, 'quick_reply_sample' => 20, 'quick_reply_min_answers' => 5, 'many_jobs_min' => 20, 'top_rated_min_tenths' => 45, 'top_rated_min_reviews' => 10])
        ->fillForm(['review_within_days' => 7, 'many_jobs_min' => 30])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = resolve(ReviewsSettings::class);
    $entry = Activity::query()->where('event', AdminLog::SETTINGS_UPDATED)->sole();

    expect($settings->review_within_days)->toBe(7)
        ->and($settings->many_jobs_min)->toBe(30)
        ->and($settings->edit_within_hours)->toBe(48)
        ->and($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->properties->get('settings'))->toBe('reviews')
        ->and($entry->attribute_changes?->get('attributes'))->toEqual(['review_within_days' => 7, 'many_jobs_min' => 30]);

    Livewire::test(ActivityLog::class)->assertTableColumnFormattedStateSet('subject_type', 'إعدادات التقييمات', $entry);
});

it('refuses review settings that make no sense', function (): void {
    actingAsAdmin();

    Livewire::test(ReviewSettings::class)
        ->fillForm(['review_within_days' => 0, 'quick_reply_sample' => 5, 'quick_reply_min_answers' => 6, 'top_rated_min_tenths' => 51, 'many_jobs_min' => null])
        ->call('save')
        ->assertHasFormErrors(['review_within_days', 'quick_reply_min_answers', 'top_rated_min_tenths', 'many_jobs_min']);

    expect(resolve(ReviewsSettings::class)->review_within_days)->toBe(14)
        ->and(Activity::query()->count())->toBe(0);
});

it('keeps إعدادات التقييمات from the other roles', function (AdminRole $role): void {
    actingAsAdmin($role);

    $this->get(ReviewSettings::getUrl())->assertForbidden();
})->with([AdminRole::Moderator, AdminRole::Sales, AdminRole::DataEntry]);
