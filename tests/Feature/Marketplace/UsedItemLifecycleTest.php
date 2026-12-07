<?php

declare(strict_types=1);

use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Enums\UserLocale;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Marketplace\Actions\ApproveUsedItem;
use App\Domains\Marketplace\Actions\ArchiveUsedItem;
use App\Domains\Marketplace\Actions\MarkUsedItemSold;
use App\Domains\Marketplace\Actions\PauseUsedItem;
use App\Domains\Marketplace\Actions\RejectUsedItem;
use App\Domains\Marketplace\Actions\ResumeUsedItem;
use App\Domains\Marketplace\Actions\SubmitUsedItem;
use App\Domains\Marketplace\Actions\TakeDownUsedItem;
use App\Domains\Marketplace\Actions\UpdateMarketplaceSettings;
use App\Domains\Marketplace\Enums\UsedItemRejectionReason;
use App\Domains\Marketplace\Events\UsedItemApproved;
use App\Domains\Marketplace\Events\UsedItemArchived;
use App\Domains\Marketplace\Events\UsedItemPaused;
use App\Domains\Marketplace\Events\UsedItemRejected;
use App\Domains\Marketplace\Events\UsedItemResumed;
use App\Domains\Marketplace\Events\UsedItemSold;
use App\Domains\Marketplace\Events\UsedItemSubmitted;
use App\Domains\Marketplace\Events\UsedItemTakenDown;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Marketplace\Notifications\UsedItemReviewed;
use App\Domains\Marketplace\Settings\MarketplaceSettings;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Exceptions\ActionNotAllowed;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Moderation\Support\ContentLog;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seller = User::factory()->withPhone()->create();
    $this->moderator = User::factory()->admin(AdminRole::Moderator)->create();
});

it('starts a new item waiting for review, never public', function (): void {
    expect(UsedItem::factory()->create()->status)->toBe(ContentStatus::PendingReview)
        ->and(UsedItem::query()->published()->count())->toBe(0);
});

it('sends a draft to review, then a moderator publishes it, stamping who and when', function (): void {
    Date::setTestNow('2026-12-06 09:00:00');
    $item = UsedItem::factory()->for($this->seller)->inStatus(ContentStatus::Draft)->create();

    $item = app(SubmitUsedItem::class)->handle($item, $this->seller);
    expect($item->status)->toBe(ContentStatus::PendingReview);

    Date::setTestNow('2026-12-06 10:30:00');
    $item = app(ApproveUsedItem::class)->handle($item, $this->moderator);

    expect($item->status)->toBe(ContentStatus::Published)
        ->and($item->reviewed_by)->toBe($this->moderator->id)
        ->and($item->reviewed_at?->toDateTimeString())->toBe('2026-12-06 10:30:00')
        ->and($item->published_at?->toDateTimeString())->toBe('2026-12-06 10:30:00');

    $item->forceFill(['status' => ContentStatus::PendingReview])->save();
    Date::setTestNow('2026-12-08 10:30:00');

    expect(app(ApproveUsedItem::class)->handle($item, $this->moderator)->published_at?->toDateTimeString())->toBe('2026-12-06 10:30:00');
});

it('rejects and takes down with a reason only, which the seller sees', function (): void {
    $pending = UsedItem::factory()->for($this->seller)->create();

    expect(fn () => app(RejectUsedItem::class)->handle($pending, $this->moderator, '   '))->toThrow(ReasonRequired::class);

    $rejected = app(RejectUsedItem::class)->handle($pending, $this->moderator, 'الصور مش واضحة.');
    expect($rejected->status)->toBe(ContentStatus::Rejected)
        ->and($rejected->rejection_reason)->toBe('الصور مش واضحة.');

    $published = UsedItem::factory()->for($this->seller)->published()->create();
    $takenDown = app(TakeDownUsedItem::class)->handle($published, $this->moderator, 'الإعلان مكرر.');

    expect($takenDown->status)->toBe(ContentStatus::Rejected)
        ->and($takenDown->rejection_reason)->toBe('الإعلان مكرر.');
});

it('pauses and resumes: straight to the public, or through review when it was edited while paused', function (): void {
    $item = UsedItem::factory()->for($this->seller)->published()->create();

    $item = app(PauseUsedItem::class)->handle($item, $this->seller);
    expect($item->status)->toBe(ContentStatus::Paused);

    $item = app(ResumeUsedItem::class)->handle($item, $this->seller);
    expect($item->status)->toBe(ContentStatus::Published);

    $item = app(PauseUsedItem::class)->handle($item, $this->seller);
    $item->forceFill(['changed_since_review' => true])->save();

    expect(app(ResumeUsedItem::class)->handle($item, $this->seller)->status)->toBe(ContentStatus::PendingReview);
});

it('ends an item as sold from published or paused only', function (): void {
    $published = UsedItem::factory()->for($this->seller)->published()->create();
    $paused = UsedItem::factory()->for($this->seller)->paused()->create();
    $draft = UsedItem::factory()->for($this->seller)->inStatus(ContentStatus::Draft)->create();

    expect(fn () => app(MarkUsedItemSold::class)->handle($draft, $this->seller))->toThrow(ActionNotAllowed::class)
        ->and(app(MarkUsedItemSold::class)->handle($published, $this->seller)->status)->toBe(ContentStatus::Sold)
        ->and(app(MarkUsedItemSold::class)->handle($paused, $this->seller)->status)->toBe(ContentStatus::Sold);
});

it('refuses every move on what is sold or archived, the moderator\'s too', function (ContentStatus $status): void {
    $item = UsedItem::factory()->for($this->seller)->inStatus($status)->create();

    $moves = [
        fn () => app(SubmitUsedItem::class)->handle($item, $this->seller),
        fn () => app(PauseUsedItem::class)->handle($item, $this->seller),
        fn () => app(ResumeUsedItem::class)->handle($item, $this->seller),
        fn () => app(MarkUsedItemSold::class)->handle($item, $this->seller),
        fn () => app(ArchiveUsedItem::class)->handle($item, $this->seller),
        fn () => app(ApproveUsedItem::class)->handle($item, $this->moderator),
        fn () => app(RejectUsedItem::class)->handle($item, $this->moderator, 'سبب.'),
        fn () => app(TakeDownUsedItem::class)->handle($item, $this->moderator, 'سبب.'),
    ];

    foreach ($moves as $move) {
        expect($move)->toThrow(ActionNotAllowed::class);
    }

    expect($item->refresh()->status)->toBe($status)
        ->and(Activity::query()->count())->toBe(0);
})->with([ContentStatus::Sold, ContentStatus::Archived]);

it('tells the caller what is allowed instead when a move is refused', function (): void {
    $item = UsedItem::factory()->for($this->seller)->published()->create();

    try {
        app(SubmitUsedItem::class)->handle($item, $this->seller);
        $this->fail('A published item is not submitted.');
    } catch (ActionNotAllowed $exception) {
        expect($exception->errors())->toBe(['allowed_actions' => ['pause', 'mark_sold', 'archive']])
            ->and($exception->status)->toBe(409);
    }
});

it('logs moderators in the admin log and sellers in the content log, with the statuses before and after', function (): void {
    $item = UsedItem::factory()->for($this->seller)->create();

    app(RejectUsedItem::class)->handle($item, $this->moderator, 'البيانات ناقصة.');
    $item->forceFill(['changed_since_review' => true])->save();
    app(SubmitUsedItem::class)->handle($item, $this->seller);

    $admin = Activity::query()->where('log_name', AdminLog::NAME)->sole();
    $owner = Activity::query()->where('log_name', ContentLog::NAME)->sole();

    expect($admin->event)->toBe('reject')
        ->and($admin->causer?->is($this->moderator))->toBeTrue()
        ->and($admin->subject?->is($item))->toBeTrue()
        ->and($admin->subject_type)->toBe('used_item')
        ->and($admin->properties->get('reason'))->toBe('البيانات ناقصة.')
        ->and($admin->attribute_changes?->toArray())->toBe(['old' => ['status' => 'pending_review'], 'attributes' => ['status' => 'rejected']])
        ->and($owner->event)->toBe('submit')
        ->and($owner->causer?->is($this->seller))->toBeTrue()
        ->and($owner->attribute_changes?->toArray())->toBe(['old' => ['status' => 'rejected'], 'attributes' => ['status' => 'pending_review']]);
});

it('dispatches one event per move, only once the transaction commits', function (): void {
    Event::fake([UsedItemSubmitted::class, UsedItemApproved::class, UsedItemRejected::class, UsedItemTakenDown::class, UsedItemPaused::class, UsedItemResumed::class, UsedItemSold::class, UsedItemArchived::class]);
    $item = UsedItem::factory()->for($this->seller)->inStatus(ContentStatus::Draft)->create();

    DB::transaction(function () use ($item): void {
        app(SubmitUsedItem::class)->handle($item, $this->seller);
        Event::assertNotDispatched(UsedItemSubmitted::class);
    });
    Event::assertDispatched(UsedItemSubmitted::class, fn (UsedItemSubmitted $event): bool => $event->contentId === $item->id
        && $event->from === ContentStatus::Draft && $event->to === ContentStatus::PendingReview);

    app(ApproveUsedItem::class)->handle($item, $this->moderator);
    app(PauseUsedItem::class)->handle($item, $this->seller);
    app(ResumeUsedItem::class)->handle($item, $this->seller);
    app(TakeDownUsedItem::class)->handle($item, $this->moderator, 'مكرر.');
    $other = UsedItem::factory()->for($this->seller)->create();
    app(RejectUsedItem::class)->handle($other, $this->moderator, 'ناقص.');
    app(MarkUsedItemSold::class)->handle(UsedItem::factory()->for($this->seller)->published()->create(), $this->seller);
    app(ArchiveUsedItem::class)->handle($other, $this->seller);

    Event::assertDispatchedTimes(UsedItemApproved::class, 1);
    Event::assertDispatchedTimes(UsedItemPaused::class, 1);
    Event::assertDispatchedTimes(UsedItemResumed::class, 1);
    Event::assertDispatched(UsedItemTakenDown::class, fn (UsedItemTakenDown $event): bool => $event->reason === 'مكرر.');
    Event::assertDispatchedTimes(UsedItemRejected::class, 1);
    Event::assertDispatchedTimes(UsedItemSold::class, 1);
    Event::assertDispatchedTimes(UsedItemArchived::class, 1);
});

it('tells the seller of each review in their own language, with the reason', function (): void {
    $english = User::factory()->withPhone()->create(['locale' => UserLocale::English]);
    $approved = UsedItem::factory()->for($this->seller)->create(['title' => 'غسالة توشيبا 7 كيلو']);
    $rejected = UsedItem::factory()->for($english)->create(['title' => 'Dell laptop']);
    $takenDown = UsedItem::factory()->for($this->seller)->published()->create(['title' => 'عجلة جبلي']);

    app(ApproveUsedItem::class)->handle($approved, $this->moderator);
    app(RejectUsedItem::class)->handle($rejected, $this->moderator, UsedItemRejectionReason::list()->compose('prohibited_item', 'A hunting rifle.', 'en'));
    app(TakeDownUsedItem::class)->handle($takenDown, $this->moderator, 'مكرر.');

    $notes = DatabaseNotification::query()->get();

    expect($notes)->toHaveCount(3)
        ->and($notes->pluck('type')->unique()->all())->toBe([UsedItemReviewed::class])
        // jsonb keeps its own key order.
        ->and($notes->firstWhere('data.used_item_id', $approved->id)?->data)->toMatchArray([
            'type' => 'used_item_approve',
            'used_item_id' => $approved->id,
            'title' => 'إعلانك اتنشر',
            'body' => 'إعلان «غسالة توشيبا 7 كيلو» بقى ظاهر للناس.',
            'reason' => null,
        ])
        ->and($notes->firstWhere('data.used_item_id', $rejected->id)?->data)->toMatchArray([
            'type' => 'used_item_reject',
            'title' => 'Your listing needs changes',
            'body' => 'Your item “Dell laptop” was not published. See why, edit it and send it again.',
            'reason' => 'This may not be sold here. Not allowed: Weapons, Medicines, Animals, Counterfeit goods. A hunting rifle.',
        ])
        ->and($notes->firstWhere('data.used_item_id', $rejected->id)?->notifiable_id)->toBe($english->id)
        ->and($notes->firstWhere('data.used_item_id', $takenDown->id)?->data)->toMatchArray(['type' => 'used_item_take_down', 'reason' => 'مكرر.']);
});

it('notifies nobody of a seller\'s own moves', function (): void {
    $item = UsedItem::factory()->for($this->seller)->published()->create();

    app(PauseUsedItem::class)->handle($item, $this->seller);
    app(MarkUsedItemSold::class)->handle($item, $this->seller);

    expect(DatabaseNotification::query()->count())->toBe(0);
});

it('offers the common reject reasons, then the marketplace\'s own, then "other", naming what is prohibited', function (): void {
    $list = UsedItemRejectionReason::list();

    expect(array_keys($list->options()))->toBe([
        'unclear_photos', 'missing_details', 'wrong_price', 'duplicate', 'wrong_category', 'contact_in_text',
        'prohibited_item', 'not_second_hand', 'service_not_item', 'other',
    ])
        ->and($list->options()['prohibited_item'])->toBe('الحاجة دي ممنوع بيعها هنا. الممنوع: أسلحة، أدوية، حيوانات، بضاعة مقلدة.')
        ->and($list->compose('not_second_hand', null, 'ar'))->toBe('ده مش حاجة مستعملة: القسم ده لحاجات السكان المستعملة، مش لبضاعة محل.')
        ->and($list->compose('service_not_item', 'ده إعلان سباك.', 'ar'))->toBe('ده خدمة مش حاجة تتباع. الخدمات مكانها قسم الصنايعية والخدمات. ده إعلان سباك.')
        ->and($list->compose('service_not_item', null, 'en'))->toBe('This is a service, not an item for sale. Services belong under craftsmen and services.')
        ->and($list->compose('other', 'كلام المراجع.', 'ar'))->toBe('كلام المراجع.');

    MarketplaceSettings::fake(['active_items_per_account' => 20, 'new_items_per_day' => 10, 'prohibited_items' => [['name_ar' => 'سجاير', 'name_en' => 'Cigarettes']]]);

    expect(UsedItemRejectionReason::list()->compose('prohibited_item', null, 'ar'))->toBe('الحاجة دي ممنوع بيعها هنا. الممنوع: سجاير.')
        ->and(UsedItemRejectionReason::list()->compose('prohibited_item', null, 'en'))->toBe('This may not be sold here. Not allowed: Cigarettes.');
});

it('saves the marketplace\'s settings that changed and logs them, the list included', function (): void {
    $admin = User::factory()->admin()->create();

    app(UpdateMarketplaceSettings::class)->handle($admin, ['active_items_per_account' => 20, 'new_items_per_day' => 10]);
    expect(Activity::query()->count())->toBe(0);

    $settings = app(UpdateMarketplaceSettings::class)->handle($admin, [
        'active_items_per_account' => 30,
        'new_items_per_day' => 10,
        'unknown' => 3,
        'prohibited_items' => [['name_ar' => ' أسلحة ', 'name_en' => 'Weapons'], ['name_ar' => '', 'name_en' => 'Nameless'], ['name_ar' => 'سجاير', 'name_en' => 'Cigarettes'], 'junk'],
    ]);

    $entry = Activity::query()->where('event', AdminLog::SETTINGS_UPDATED)->sole();

    expect($settings->active_items_per_account)->toBe(30)
        ->and(app(MarketplaceSettings::class)->refresh()->prohibited_items)->toBe([['name_ar' => 'أسلحة', 'name_en' => 'Weapons'], ['name_ar' => 'سجاير', 'name_en' => 'Cigarettes']])
        ->and($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->properties->get('settings'))->toBe('marketplace')
        ->and(array_keys($entry->attribute_changes?->get('attributes') ?? []))->toEqualCanonicalizing(['active_items_per_account', 'prohibited_items'])
        ->and($entry->attribute_changes?->get('old')['active_items_per_account'] ?? null)->toBe(20);
});
