<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Enums\UserLocale;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Marketplace\Actions\ShowMarketplaceOptions;
use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Marketplace\Settings\MarketplaceSettings as MarketplaceLimits;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\RealEstate\Models\Property;
use App\Filament\Pages\ActivityLog;
use App\Filament\Pages\MarketplaceSettings;
use App\Filament\Pages\ReviewQueue;
use App\Filament\Resources\UsedItems\Pages\ListUsedItems;
use App\Filament\Resources\UsedItems\Pages\ViewUsedItem;
use App\Filament\Resources\UsedItems\UsedItemResource;
use App\Filament\Review\ReviewKinds;
use App\Filament\Widgets\PendingReview;
use Brick\Money\Money;
use Filament\Actions\Testing\TestAction;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('public');
    Storage::fake('local');
});

it('shows المستعمل to the roles that may: moderators and super admins act, data entry reads', function (AdminRole $role, int $status): void {
    actingAsAdmin($role);
    $item = UsedItem::factory()->create();

    $this->get(UsedItemResource::getUrl('index'))->assertStatus($status);
    $this->get(UsedItemResource::getUrl('view', ['record' => $item]))->assertStatus($status);
})->with([
    'super_admin' => [AdminRole::SuperAdmin, 200],
    'moderator' => [AdminRole::Moderator, 200],
    'data_entry' => [AdminRole::DataEntry, 200],
    'sales' => [AdminRole::Sales, 403],
]);

it('has no page to create or edit a used item: admins never write a resident\'s item', function (): void {
    actingAsAdmin();

    expect(array_keys(UsedItemResource::getPages()))->toBe(['index', 'view'])
        ->and(UsedItemResource::canCreate())->toBeFalse()
        ->and(UsedItemResource::getNavigationLabel())->toBe('المستعمل');
});

it('lists used items with a tab per status and filters by category, condition, district and negotiable', function (): void {
    actingAsAdmin();
    $city = City::factory()->create();
    $district = District::factory()->for($city)->create();
    $pending = UsedItem::factory()->create(['category' => UsedItemCategory::Books, 'condition' => ItemCondition::Fair, 'negotiable' => false]);
    $published = UsedItem::factory()->published()->create(['title' => 'غسالة توشيبا 7 كيلو', 'category' => UsedItemCategory::Appliances, 'condition' => ItemCondition::Good, 'negotiable' => true]);
    $sold = UsedItem::factory()->recycle($city)->inStatus(ContentStatus::Sold)->create(['district_id' => $district->id, 'category' => UsedItemCategory::Kids, 'condition' => ItemCondition::Good, 'negotiable' => false]);

    Livewire::test(ListUsedItems::class)
        ->assertCanSeeTableRecords([$pending, $published, $sold])
        ->assertSee('غسالة توشيبا 7 كيلو')
        ->assertSee('أجهزة منزلية')
        ->set('activeTab', 'pending_review')
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$published, $sold])
        ->set('activeTab', 'sold')
        ->assertCanSeeTableRecords([$sold])
        ->assertCanNotSeeTableRecords([$published, $pending])
        ->set('activeTab', 'all')
        ->filterTable('category', ['appliances', 'kids'])
        ->assertCanSeeTableRecords([$published, $sold])
        ->assertCanNotSeeTableRecords([$pending])
        ->resetTableFilters()
        ->filterTable('condition', 'fair')
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$published, $sold])
        ->resetTableFilters()
        ->filterTable('district', $district->id)
        ->assertCanSeeTableRecords([$sold])
        ->assertCanNotSeeTableRecords([$pending, $published])
        ->resetTableFilters()
        ->filterTable('negotiable', true)
        ->assertCanSeeTableRecords([$published])
        ->assertCanNotSeeTableRecords([$pending, $sold]);
});

it('shows an item\'s page: details, the seller with a masked number, and Western digits', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $item = UsedItem::factory()->for(User::factory()->withPhone('01012345678')->state(['name' => 'منى إبراهيم']))->create([
        'title' => 'غسالة توشيبا 7 كيلو',
        'price' => Money::of('4500.50', 'EGP'),
        'category' => UsedItemCategory::Appliances,
        'condition' => ItemCondition::LikeNew,
    ]);

    $html = Livewire::test(ViewUsedItem::class, ['record' => $item->getRouteKey()])
        ->assertSee('غسالة توشيبا 7 كيلو')
        ->assertSee('أجهزة منزلية')
        ->assertSee('زي الجديد')
        ->assertSee('منى إبراهيم')
        ->assertSee('4,500.50')
        ->assertDontSee('01012345678')
        ->html();

    expect(Str::match('/[٠-٩]/u', $html))->toBe('')
        ->and($html)->not->toContain('1012345678');
});

it('approves from the item\'s page, into the log and the seller\'s notifications', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $item = UsedItem::factory()->for(User::factory()->withPhone())->create();

    Livewire::test(ViewUsedItem::class, ['record' => $item->getRouteKey()])
        ->assertActionVisible('approve')
        ->assertActionVisible('reject')
        ->assertActionHidden('takeDown')
        ->callAction('approve')
        ->assertNotified((string) __('admin.review.approved'));

    expect($item->refresh()->status)->toBe(ContentStatus::Published)
        ->and($item->reviewed_by)->toBe($moderator->id)
        ->and(Activity::query()->where('log_name', AdminLog::NAME)->where('event', 'approve')->sole()->subject_type)->toBe('used_item')
        ->and(DatabaseNotification::query()->sole()->data['type'])->toBe('used_item_approve');
});

it('rejects and takes down with the marketplace\'s own reasons, written in the seller\'s language', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $pending = UsedItem::factory()->for(User::factory()->state(['locale' => UserLocale::English]))->create();
    $published = UsedItem::factory()->published()->create();

    Livewire::test(ViewUsedItem::class, ['record' => $pending->getRouteKey()])
        ->callAction('reject', ['reason' => null])
        ->assertHasFormErrors(['reason' => 'required']);

    Livewire::test(ViewUsedItem::class, ['record' => $pending->getRouteKey()])
        ->callAction('reject', ['reason' => 'prohibited_item', 'details' => 'An air rifle.'])
        ->assertHasNoFormErrors();

    Livewire::test(ViewUsedItem::class, ['record' => $published->getRouteKey()])
        ->assertActionHidden('approve')
        ->assertActionHidden('reject')
        ->callAction('takeDown', ['reason' => 'service_not_item'])
        ->assertHasNoFormErrors();

    expect($pending->refresh()->status)->toBe(ContentStatus::Rejected)
        ->and($pending->rejection_reason)->toBe('This may not be sold here. Not allowed: Weapons, Medicines, Animals, Counterfeit goods. An air rifle.')
        ->and($published->refresh()->status)->toBe(ContentStatus::Rejected)
        ->and($published->rejection_reason)->toBe('ده خدمة مش حاجة تتباع. الخدمات مكانها قسم الصنايعية والخدمات.');
});

it('offers no move on what is sold or archived', function (ContentStatus $status): void {
    actingAsAdmin(AdminRole::Moderator);
    $item = UsedItem::factory()->inStatus($status)->create();

    Livewire::test(ViewUsedItem::class, ['record' => $item->getRouteKey()])
        ->assertActionHidden('approve')
        ->assertActionHidden('reject')
        ->assertActionHidden('takeDown');
})->with([ContentStatus::Sold, ContentStatus::Archived]);

it('lets data entry read an item and nothing more', function (): void {
    actingAsAdmin(AdminRole::DataEntry);
    $item = UsedItem::factory()->for(User::factory()->withPhone())->create();

    Livewire::test(ViewUsedItem::class, ['record' => $item->getRouteKey()])
        ->assertActionHidden('approve')
        ->assertActionHidden('reject')
        ->assertActionHidden('revealOwnerPhone');

    expect(resolve(ReviewKinds::class)->for(User::factory()->admin(AdminRole::DataEntry)->create()))->toBe([]);
});

it('shows a seller\'s number to those allowed any account\'s number, logged without the number', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $item = UsedItem::factory()->for(User::factory()->withPhone('01012345678'))->create();

    Livewire::test(ViewUsedItem::class, ['record' => $item->getRouteKey()])
        ->callAction('revealOwnerPhone')
        ->assertNotified((string) __('admin.users.actions.revealed_phone', ['phone' => '01012345678']));

    $entry = Activity::query()->where('event', 'phone_revealed')->sole();

    expect($entry->causer?->is($moderator))->toBeTrue()
        ->and($entry->subject_type)->toBe('used_item')
        ->and(json_encode($entry->toArray()))->not->toContain('1012345678');
});

it('registers المستعمل in المراجعة, with its price and its own reject reasons', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $item = UsedItem::factory()->create(['title' => 'عجلة جبلي مقاس 26', 'price' => Money::of(3500, 'EGP')]);
    $edited = UsedItem::factory()->create(['published_at' => now()->subDay()]);
    $property = Property::factory()->create();

    expect(array_keys(resolve(ReviewKinds::class)->for($moderator)))->toBe(['properties', 'providers', 'places', 'used_items']);

    Livewire::withQueryParams(['kind' => 'used_items'])->test(ReviewQueue::class)
        ->assertCanSeeTableRecords([$item, $edited])
        ->assertSee('عجلة جبلي مقاس 26')
        ->assertSee('3,500.00')
        ->assertSee((string) __('admin.review.flags.edited'))
        ->callAction(TestAction::make('reject')->table($item), ['reason' => 'not_second_hand'])
        ->assertHasNoFormErrors()
        ->callAction(TestAction::make('approve')->table($edited));

    expect($item->refresh()->status)->toBe(ContentStatus::Rejected)
        ->and($item->rejection_reason)->toBe('ده مش حاجة مستعملة: القسم ده لحاجات السكان المستعملة، مش لبضاعة محل.')
        ->and($edited->refresh()->status)->toBe(ContentStatus::Published)
        ->and($property->refresh()->status)->toBe(ContentStatus::PendingReview);
});

it('does not offer the marketplace\'s reasons for another kind', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $property = Property::factory()->create();

    Livewire::withQueryParams(['kind' => 'properties'])->test(ReviewQueue::class)
        ->callAction(TestAction::make('reject')->table($property), ['reason' => 'prohibited_item'])
        ->assertHasFormErrors(['reason']);

    expect($property->refresh()->status)->toBe(ContentStatus::PendingReview);
});

it('approves the selected used items at once, one log entry each, and counts them on the dashboard', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $items = UsedItem::factory()->count(3)->create();

    expect(ReviewQueue::getNavigationBadge())->toBe('3');
    Livewire::test(PendingReview::class)->assertSee((string) __('admin.used_items.plural'));

    Livewire::withQueryParams(['kind' => 'used_items'])->test(ReviewQueue::class)
        ->selectTableRecords($items)
        ->callAction(TestAction::make('approveSelected')->table()->bulk())
        ->assertHasNoErrors();

    expect(UsedItem::query()->published()->count())->toBe(3)
        ->and(Activity::query()->where('event', 'approve')->count())->toBe(3);
});

it('edits the limits and the prohibited list on إعدادات المستعمل, super admins only, logged', function (): void {
    $admin = actingAsAdmin();
    $this->get(MarketplaceSettings::getUrl())->assertOk();
    // The app's options are cached: saving must forget them.
    app(ShowMarketplaceOptions::class)->handle();

    Livewire::test(MarketplaceSettings::class)
        ->assertSchemaStateSet(['active_items_per_account' => 20, 'new_items_per_day' => 10])
        ->fillForm([
            'active_items_per_account' => 25,
            'prohibited_items' => [['name_ar' => 'أسلحة', 'name_en' => 'Weapons'], ['name_ar' => 'سجاير', 'name_en' => 'Cigarettes']],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = resolve(MarketplaceLimits::class);
    $entry = Activity::query()->where('event', AdminLog::SETTINGS_UPDATED)->sole();

    expect($settings->active_items_per_account)->toBe(25)
        ->and($settings->new_items_per_day)->toBe(10)
        ->and($settings->prohibited_items)->toBe([['name_ar' => 'أسلحة', 'name_en' => 'Weapons'], ['name_ar' => 'سجاير', 'name_en' => 'Cigarettes']])
        ->and(app(ShowMarketplaceOptions::class)->handle()['prohibited_items'])->toBe($settings->prohibited_items)
        ->and($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->attribute_changes?->get('old')['active_items_per_account'] ?? null)->toBe(20)
        ->and($entry->attribute_changes?->get('attributes')['active_items_per_account'] ?? null)->toBe(25);

    Livewire::test(ActivityLog::class)->assertTableColumnFormattedStateSet('subject_type', 'إعدادات المستعمل', $entry);
});

it('refuses limits that make no sense and a prohibited entry without both names', function (): void {
    actingAsAdmin();

    Livewire::test(MarketplaceSettings::class)
        ->fillForm(['active_items_per_account' => 0, 'new_items_per_day' => null, 'prohibited_items' => [['name_ar' => 'سجاير', 'name_en' => '']]])
        ->call('save')
        ->assertHasFormErrors(['active_items_per_account', 'new_items_per_day']);

    expect(resolve(MarketplaceLimits::class)->active_items_per_account)->toBe(20)
        ->and(Activity::query()->count())->toBe(0);
});

it('keeps إعدادات المستعمل from the other roles', function (AdminRole $role): void {
    actingAsAdmin($role);

    $this->get(MarketplaceSettings::getUrl())->assertForbidden();
})->with([AdminRole::Moderator, AdminRole::Sales, AdminRole::DataEntry]);
