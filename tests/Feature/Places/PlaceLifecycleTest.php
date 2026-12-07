<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Exceptions\ActionNotAllowed;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Moderation\Support\ContentLog;
use App\Domains\Places\Actions\AddPlace;
use App\Domains\Places\Actions\ApprovePlace;
use App\Domains\Places\Actions\ArchivePlace;
use App\Domains\Places\Actions\EditUnownedPlace;
use App\Domains\Places\Actions\PausePlace;
use App\Domains\Places\Actions\RejectPlace;
use App\Domains\Places\Actions\ResumePlace;
use App\Domains\Places\Actions\SetOpeningHours;
use App\Domains\Places\Actions\SubmitPlace;
use App\Domains\Places\Actions\TakeDownPlace;
use App\Domains\Places\Actions\UpdatePlaceSettings;
use App\Domains\Places\Data\OpeningShift;
use App\Domains\Places\Events\PlaceApproved;
use App\Domains\Places\Events\PlaceArchived;
use App\Domains\Places\Events\PlacePaused;
use App\Domains\Places\Events\PlaceRejected;
use App\Domains\Places\Events\PlaceResumed;
use App\Domains\Places\Events\PlaceSubmitted;
use App\Domains\Places\Events\PlaceTakenDown;
use App\Domains\Places\Exceptions\PlaceAlreadyOwned;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\Places\Settings\PlaceSettings;
use App\Support\Geo\Point;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->owner = User::factory()->withPhone()->create();
    $this->moderator = User::factory()->admin(AdminRole::Moderator)->create();
    $this->travelTo(CarbonImmutable::parse('2026-12-04 11:00:00', 'UTC'));
});

it('moves a place through each Action, with the review\'s columns and its own event after commit', function (string $action, ContentStatus $from, ContentStatus $to, string $event, bool $byModerator): void {
    Event::fake([$event]);
    $place = Place::factory()->for($this->owner)->inStatus($from)->create();
    $by = $byModerator ? $this->moderator : $this->owner;

    $moved = in_array($action, [RejectPlace::class, TakeDownPlace::class], true)
        ? app($action)->handle($place, $by, 'الصور مش واضحة.')
        : app($action)->handle($place, $by);

    expect($moved->status)->toBe($to);
    Event::assertDispatched($event, fn ($dispatched): bool => $dispatched->contentId === $place->id && $dispatched->from === $from && $dispatched->to === $to);

    $entry = Activity::query()->where('subject_id', $place->id)->sole();
    expect($entry->log_name)->toBe($byModerator ? AdminLog::NAME : ContentLog::NAME)
        ->and($entry->causer_id)->toBe($by->id)
        ->and($entry->attribute_changes?->get('attributes'))->toBe(['status' => $to->value]);
})->with([
    'submit' => [SubmitPlace::class, ContentStatus::Draft, ContentStatus::PendingReview, PlaceSubmitted::class, false],
    'approve' => [ApprovePlace::class, ContentStatus::PendingReview, ContentStatus::Published, PlaceApproved::class, true],
    'reject' => [RejectPlace::class, ContentStatus::PendingReview, ContentStatus::Rejected, PlaceRejected::class, true],
    'take down' => [TakeDownPlace::class, ContentStatus::Published, ContentStatus::Rejected, PlaceTakenDown::class, true],
    'pause' => [PausePlace::class, ContentStatus::Published, ContentStatus::Paused, PlacePaused::class, false],
    'resume' => [ResumePlace::class, ContentStatus::Paused, ContentStatus::Published, PlaceResumed::class, false],
    'archive' => [ArchivePlace::class, ContentStatus::Published, ContentStatus::Archived, PlaceArchived::class, false],
]);

it('stamps an approval and keeps the first publication date', function (): void {
    $place = Place::factory()->for($this->owner)->create();

    $approved = app(ApprovePlace::class)->handle($place, $this->moderator);

    expect($approved->reviewed_by)->toBe($this->moderator->id)
        ->and($approved->published_at?->toIso8601ZuluString())->toBe('2026-12-04T11:00:00Z')
        ->and($approved->rejection_reason)->toBeNull();

    $this->travel(3)->days();
    app(TakeDownPlace::class)->handle($approved, $this->moderator, 'مخالف.');
    expect($approved->refresh()->rejection_reason)->toBe('مخالف.')->and($approved->published_at?->toIso8601ZuluString())->toBe('2026-12-04T11:00:00Z');
});

it('needs a reason to refuse, and refuses a move the status does not allow', function (): void {
    $place = Place::factory()->for($this->owner)->create();

    expect(fn () => app(RejectPlace::class)->handle($place, $this->moderator, ' '))->toThrow(ReasonRequired::class)
        ->and(fn () => app(PausePlace::class)->handle($place, $this->owner))->toThrow(ActionNotAllowed::class)
        ->and($place->refresh()->status)->toBe(ContentStatus::PendingReview);
});

it('tells the owner of each review in their language, and nobody for a place without an owner', function (string $action, string $type, string $title): void {
    $place = Place::factory()->for($this->owner)->inStatus($action === TakeDownPlace::class ? ContentStatus::Published : ContentStatus::PendingReview)->create(['name' => 'صيدلية الشفاء']);
    $unowned = Place::factory()->unclaimed()->inStatus($place->status)->create();

    foreach ([$place, $unowned] as $reviewed) {
        $action === ApprovePlace::class ? app($action)->handle($reviewed, $this->moderator) : app($action)->handle($reviewed, $this->moderator, 'الصور مش واضحة.');
    }

    $notification = $this->owner->notifications()->sole();
    expect($notification->data)->toMatchArray([
        'type' => $type,
        'place_id' => $place->id,
        'title' => $title,
        'body' => $notification->data['body'],
        'reason' => $action === ApprovePlace::class ? null : 'الصور مش واضحة.',
    ])->and($notification->data['body'])->toContain('صيدلية الشفاء')
        ->and(DatabaseNotification::query()->count())->toBe(1);
})->with([
    'approved' => [ApprovePlace::class, 'place_approve', 'مكانك اتنشر'],
    'rejected' => [RejectPlace::class, 'place_reject', 'مكانك محتاج تعديل'],
    'taken down' => [TakeDownPlace::class, 'place_take_down', 'مكانك اتشال'],
]);

it('adds a place for the team with no owner, waiting for review, in the admin log', function (): void {
    $admin = User::factory()->admin(AdminRole::DataEntry)->create();
    $district = District::factory()->for(City::factory())->create();
    $category = PlaceCategory::factory()->create();

    $place = app(AddPlace::class)->handle($admin, [
        'name' => 'مخبز السلام', 'place_category_id' => $category->id, 'district_id' => $district->id,
        'location' => new Point(30.37, 30.51), 'phone' => PhoneNumber::fromMobileOrLandline('0482601234'), 'delivers' => false,
    ]);

    expect($place->user_id)->toBeNull()
        ->and($place->status)->toBe(ContentStatus::PendingReview)
        ->and($place->city_id)->toBe($district->city_id)
        ->and($place->published_at)->toBeNull();

    $entry = Activity::query()->where('event', 'place_added')->sole();
    expect($entry->log_name)->toBe(AdminLog::NAME)->and($entry->causer_id)->toBe($admin->id)->and($entry->subject_id)->toBe($place->id);
});

it('lets the team correct a place nobody owns, keeping its status and logging what changed without a number', function (): void {
    $admin = User::factory()->admin(AdminRole::DataEntry)->create();
    $place = Place::factory()->unclaimed()->published()->create(['name' => 'مخبز السلام', 'delivers' => false, 'phone' => PhoneNumber::fromMobileOrLandline('0482601234')]);

    $edited = app(EditUnownedPlace::class)->handle($place, $admin, ['name' => 'مخبز السلام الجديد', 'phone' => PhoneNumber::from('01012345678'), 'delivers' => true, 'location' => new Point(30.4, 30.5)]);

    expect($edited->name)->toBe('مخبز السلام الجديد')
        ->and($edited->status)->toBe(ContentStatus::Published)
        // The search text holds words without the article (DECISIONS 143).
        ->and($edited->search_text)->toContain('جديد');

    $entry = Activity::query()->where('event', 'place_edited')->sole();
    $logged = json_encode($entry->toArray(), JSON_UNESCAPED_UNICODE);
    expect($entry->causer_id)->toBe($admin->id)
        ->and($entry->attribute_changes?->get('attributes'))->toMatchArray(['name' => 'مخبز السلام الجديد', 'phone' => 'changed', 'location' => 'changed'])
        ->and($entry->attribute_changes?->get('old'))->toMatchArray(['name' => 'مخبز السلام'])
        ->and($logged)->not->toContain('1012345678')->not->toContain('482601234');

    // The same values again change and log nothing.
    app(EditUnownedPlace::class)->handle($edited, $admin, ['name' => 'مخبز السلام الجديد', 'delivers' => true]);
    expect(Activity::query()->where('event', 'place_edited')->count())->toBe(1);
});

it('does not let the team edit a place that has an owner', function (): void {
    $admin = User::factory()->admin(AdminRole::DataEntry)->create();
    $place = Place::factory()->for($this->owner)->published()->create(['name' => 'ملك صاحبه']);

    expect(fn () => app(EditUnownedPlace::class)->handle($place, $admin, ['name' => 'اسم تاني']))->toThrow(PlaceAlreadyOwned::class)
        ->and($place->refresh()->name)->toBe('ملك صاحبه');
});

it('logs the hours an admin sets, and not the ones an owner sets', function (): void {
    $admin = User::factory()->admin(AdminRole::DataEntry)->create();
    $unowned = Place::factory()->unclaimed()->create();
    $owned = Place::factory()->for($this->owner)->create();
    $week = [new OpeningShift(0, '09:00', '17:00'), new OpeningShift(1, '09:00', '17:00')];

    app(SetOpeningHours::class)->handle($unowned, $admin, $week);
    app(SetOpeningHours::class)->handle($owned, $this->owner, $week);

    $entry = Activity::query()->where('event', 'place_hours_set')->sole();
    expect($entry->subject_id)->toBe($unowned->id)
        ->and($entry->causer_id)->toBe($admin->id)
        ->and($unowned->openingHours()->count())->toBe(2)
        ->and($owned->openingHours()->count())->toBe(2);
});

it('saves the places\' settings that changed and logs them', function (): void {
    PlaceSettings::fake(['active_offers_per_place' => 5]);
    $admin = User::factory()->admin()->create();

    app(UpdatePlaceSettings::class)->handle($admin, ['active_offers_per_place' => 5]);
    expect(Activity::query()->count())->toBe(0);

    $settings = app(UpdatePlaceSettings::class)->handle($admin, ['active_offers_per_place' => 8, 'unknown' => 3]);

    $entry = Activity::query()->where('event', AdminLog::SETTINGS_UPDATED)->sole();
    expect($settings->active_offers_per_place)->toBe(8)
        ->and($entry->properties?->get('settings'))->toBe('places')
        ->and($entry->attribute_changes?->get('old'))->toBe(['active_offers_per_place' => 5])
        ->and($entry->attribute_changes?->get('attributes'))->toBe(['active_offers_per_place' => 8]);
});
