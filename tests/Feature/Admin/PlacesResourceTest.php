<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Media\Models\Media;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Actions\ApprovePlace;
use App\Domains\Places\Actions\RejectPlace;
use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Models\OpeningHour;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\Places\Models\PlaceClaim;
use App\Domains\Places\Models\PlaceItem;
use App\Domains\Places\Models\PlaceOffer;
use App\Domains\Places\Settings\PlaceSettings as PlaceLimits;
use App\Domains\RealEstate\Models\Property;
use App\Filament\Pages\ActivityLog;
use App\Filament\Pages\PlaceSettings;
use App\Filament\Pages\ReviewQueue;
use App\Filament\Resources\PlaceClaims\Pages\ListPlaceClaims;
use App\Filament\Resources\PlaceClaims\Pages\ViewPlaceClaim;
use App\Filament\Resources\PlaceClaims\PlaceClaimResource;
use App\Filament\Resources\Places\Pages\CreatePlace;
use App\Filament\Resources\Places\Pages\EditPlace;
use App\Filament\Resources\Places\Pages\ListPlaces;
use App\Filament\Resources\Places\Pages\ViewPlace;
use App\Filament\Resources\Places\PlaceResource;
use App\Filament\Resources\Places\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\Places\RelationManagers\OffersRelationManager;
use App\Filament\Review\ReviewKinds;
use App\Filament\Widgets\PendingReview;
use App\Support\PhoneNumber;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Images;

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('public');
    Storage::fake('local');
    // Friday 2026-12-04, 13:00 in Cairo.
    $this->travelTo(CarbonImmutable::parse('2026-12-04 11:00:00', 'UTC'));
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function placeForm(array $overrides = []): array
{
    return [
        'name' => 'صيدلية الشفاء',
        'place_category_id' => PlaceCategory::factory()->create(['name_ar' => 'صيدليات'])->id,
        'description' => 'صيدلية ومستلزمات طبية.',
        'district_id' => District::factory()->for(City::factory())->create()->id,
        'address_note' => 'بجوار البنك الأهلي',
        'phone' => '048 260 1234',
        'whatsapp' => '01012345678',
        'delivers' => true,
        'latitude' => 30.3705,
        'longitude' => 30.5085,
        ...$overrides,
    ];
}

function claimWaiting(?Place $place = null, ?User $claimant = null): PlaceClaim
{
    $claim = PlaceClaim::factory()
        ->for($place ?? Place::factory()->unclaimed()->published()->create(['name' => 'صيدلية الحياة']))
        ->for($claimant ?? User::factory()->withPhone()->create(['name' => 'منى السيد']))
        ->create(['note' => 'أنا صاحبة الصيدلية ومعايا السجل التجاري.']);
    app(AddImage::class)->handle($claim, PlaceClaim::PROOF, Images::file(Images::jpeg()));
    app(AddImage::class)->handle($claim, PlaceClaim::PROOF, Images::file(Images::jpeg()));

    return $claim->refresh();
}

it('shows الأماكن to the roles that may: data entry adds and edits, moderators read and review', function (AdminRole $role, int $list, int $create, int $edit): void {
    actingAsAdmin($role);
    $place = Place::factory()->unclaimed()->create();

    $this->get(PlaceResource::getUrl('index'))->assertStatus($list);
    $this->get(PlaceResource::getUrl('view', ['record' => $place]))->assertStatus($list);
    $this->get(PlaceResource::getUrl('create'))->assertStatus($create);
    $this->get(PlaceResource::getUrl('edit', ['record' => $place]))->assertStatus($edit);
})->with([
    'super_admin' => [AdminRole::SuperAdmin, 200, 200, 200],
    'moderator' => [AdminRole::Moderator, 200, 403, 403],
    'data_entry' => [AdminRole::DataEntry, 200, 200, 200],
    'sales' => [AdminRole::Sales, 403, 403, 403],
]);

it('closes the edit page of a place that has an owner, for everyone: its details are the owner\'s', function (AdminRole $role): void {
    actingAsAdmin($role);
    $place = Place::factory()->published()->create();

    $this->get(PlaceResource::getUrl('edit', ['record' => $place]))->assertForbidden();
    $this->get(PlaceResource::getUrl('view', ['record' => $place]))->assertOk()->assertSee(__('admin.places.owned_help'));

    Livewire::test(ViewPlace::class, ['record' => $place->id])
        ->assertActionHidden('edit')
        ->assertActionHidden('editHours');
})->with([AdminRole::SuperAdmin, AdminRole::DataEntry]);

it('lists places with a tab per status and the filters of the brief: category, district, owner, open now', function (): void {
    actingAsAdmin();
    $city = City::factory()->create();
    $district = District::factory()->for($city)->create();
    $restaurants = PlaceCategory::factory()->create(['name_ar' => 'مطاعم']);
    $grills = PlaceCategory::factory()->create(['parent_id' => $restaurants->id, 'name_ar' => 'مشويات']);
    $pending = Place::factory()->unclaimed()->create();
    $grill = Place::factory()->for($grills, 'category')->published()->create(['name' => 'مشويات الحاتي']);
    $elsewhere = Place::factory()->recycle($city)->unclaimed()->published()->create(['district_id' => $district->id]);
    OpeningHour::factory()->for($grill)->create(['weekday' => 5, 'opens_at' => '12:00', 'closes_at' => '02:00']);
    OpeningHour::factory()->for($elsewhere)->create(['weekday' => 5, 'opens_at' => '17:00', 'closes_at' => '23:00']);

    Livewire::test(ListPlaces::class)
        ->assertCanSeeTableRecords([$pending, $grill, $elsewhere])
        ->assertSee('مشويات الحاتي')
        ->assertSee(__('admin.places.no_owner'))
        ->set('activeTab', 'pending_review')
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$grill, $elsewhere])
        ->set('activeTab', 'all')
        // A parent category includes its subcategories.
        ->filterTable('category', $restaurants->id)
        ->assertCanSeeTableRecords([$grill])
        ->assertCanNotSeeTableRecords([$pending, $elsewhere])
        ->resetTableFilters()
        ->filterTable('district', $district->id)
        ->assertCanSeeTableRecords([$elsewhere])
        ->assertCanNotSeeTableRecords([$pending, $grill])
        ->resetTableFilters()
        ->filterTable('has_owner', true)
        ->assertCanSeeTableRecords([$grill])
        ->assertCanNotSeeTableRecords([$pending, $elsewhere])
        ->filterTable('has_owner', false)
        ->assertCanSeeTableRecords([$pending, $elsewhere])
        ->assertCanNotSeeTableRecords([$grill])
        ->resetTableFilters()
        ->filterTable('open_now')
        ->assertCanSeeTableRecords([$grill])
        ->assertCanNotSeeTableRecords([$pending, $elsewhere]);
});

it('lets data entry add a place: no owner, waiting for review, logged, never published by itself', function (): void {
    $admin = actingAsAdmin(AdminRole::DataEntry);
    $form = placeForm();

    Livewire::test(CreatePlace::class)
        ->fillForm($form)
        ->call('create')
        ->assertHasNoFormErrors();

    $place = Place::query()->sole();
    expect($place->user_id)->toBeNull()
        ->and($place->status)->toBe(ContentStatus::PendingReview)
        ->and($place->name)->toBe('صيدلية الشفاء')
        ->and($place->phone?->e164())->toBe('+20482601234')
        ->and($place->whatsapp?->e164())->toBe('+201012345678')
        ->and($place->location?->latitude)->toBe(30.3705)
        ->and($place->city_id)->toBe(District::query()->findOrFail($form['district_id'])->city_id)
        ->and($place->delivers)->toBeTrue();

    $entry = Activity::query()->where('event', 'place_added')->sole();
    expect($entry->causer?->is($admin))->toBeTrue()->and($entry->log_name)->toBe(AdminLog::NAME);

    // Nobody sees it in the app until a moderator approves it.
    $this->getJson('/api/v1/places')->assertJsonCount(0, 'data');
});

it('checks the place\'s form', function (array $overrides, string $field): void {
    actingAsAdmin(AdminRole::DataEntry);

    Livewire::test(CreatePlace::class)
        ->fillForm(placeForm($overrides))
        ->call('create')
        ->assertHasFormErrors([$field]);

    expect(Place::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => ''], 'name'],
    'no category' => [['place_category_id' => null], 'place_category_id'],
    'no pin' => [['latitude' => null], 'latitude'],
    'a phone that is not Egyptian' => [['phone' => '+1 202 555 0100'], 'phone'],
    'a landline for WhatsApp' => [['whatsapp' => '0482601234'], 'whatsapp'],
]);

it('lets data entry correct a place nobody owns, keeping its status, logged', function (): void {
    $admin = actingAsAdmin(AdminRole::DataEntry);
    $place = Place::factory()->unclaimed()->published()->create(['name' => 'مخبز السلام', 'delivers' => false]);

    Livewire::test(EditPlace::class, ['record' => $place->id])
        ->assertSchemaStateSet(['name' => 'مخبز السلام', 'latitude' => $place->location?->latitude])
        ->fillForm(['name' => 'مخبز السلام الجديد', 'delivers' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($place->refresh()->name)->toBe('مخبز السلام الجديد')
        ->and($place->delivers)->toBeTrue()
        ->and($place->status)->toBe(ContentStatus::Published)
        ->and(Activity::query()->where('event', 'place_edited')->sole()->causer?->is($admin))->toBeTrue();
});

it('edits the week\'s hours in one editor, refusing shifts that overlap', function (): void {
    $admin = actingAsAdmin(AdminRole::DataEntry);
    $place = Place::factory()->unclaimed()->create();
    OpeningHour::factory()->for($place)->create(['weekday' => 5, 'opens_at' => '09:00', 'closes_at' => '17:00']);
    $empty = array_fill_keys(array_map(fn (int $day): string => "day_{$day}", range(0, 6)), []);

    Livewire::test(EditPlace::class, ['record' => $place->id])
        ->mountAction('editHours')
        ->assertActionDataSet(fn (array $data): bool => array_first($data['day_5'])['opens_at'] === '09:00' && $data['day_0'] === [])
        ->setActionData([...$empty, 'day_5' => [['opens_at' => '10:00', 'closes_at' => '15:00'], ['opens_at' => '17:00', 'closes_at' => '02:00']], 'day_6' => [['opens_at' => '00:00', 'closes_at' => '00:00']]])
        ->callMountedAction()
        // Friday's night shift runs into Saturday, which is open for 24 hours: they overlap.
        ->assertNotified(__('errors.opening_hours_overlap'));

    expect($place->openingHours()->count())->toBe(1);

    Livewire::test(EditPlace::class, ['record' => $place->id])
        ->callAction('editHours', [...$empty, 'day_5' => [['opens_at' => '10:00', 'closes_at' => '15:00'], ['opens_at' => '17:00', 'closes_at' => '23:00']], 'day_6' => [['opens_at' => '00:00', 'closes_at' => '00:00']]])
        ->assertHasNoActionErrors()
        ->assertNotified(__('admin.places.hours.saved'));

    expect($place->openingHours()->get()->map(fn (OpeningHour $hour): array => [$hour->weekday, substr($hour->opens_at, 0, 5), substr($hour->closes_at, 0, 5)])->all())
        ->toBe([[5, '10:00', '15:00'], [5, '17:00', '23:00'], [6, '00:00', '00:00']])
        ->and(Activity::query()->where('event', 'place_hours_set')->sole()->causer?->is($admin))->toBeTrue();
});

it('shows a place\'s page: numbers, hours, the exact pin, the owner masked, and its history', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $owner = User::factory()->withPhone('01012345678')->create(['name' => 'صاحب المشويات']);
    $place = Place::factory()->for($owner)->create(['name' => 'مشويات الحاتي', 'phone' => PhoneNumber::fromMobileOrLandline('0482601234')]);
    OpeningHour::factory()->for($place)->create(['weekday' => 5, 'opens_at' => '12:00', 'closes_at' => '02:00']);
    app(ApprovePlace::class)->handle($place, $moderator);

    $this->get(PlaceResource::getUrl('view', ['record' => $place]))
        ->assertOk()
        ->assertSee('مشويات الحاتي')
        ->assertSee('0482601234')
        ->assertSee('12:00 – 02:00')
        ->assertSee(__('admin.places.open_now'))
        ->assertSee('صاحب المشويات')
        ->assertSee('010*****678')
        ->assertDontSee('01012345678')
        ->assertSee(__('admin.activity.events.approve'));
});

it('offers a moderator the moves the status allows, and approves, rejects and takes down through the Actions', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $owner = User::factory()->create();
    $place = Place::factory()->for($owner)->create(['name' => 'مخبز السلام']);

    Livewire::test(ViewPlace::class, ['record' => $place->id])
        ->assertActionVisible('approve')->assertActionVisible('reject')->assertActionHidden('takeDown')
        ->callAction('approve')
        ->assertNotified(__('admin.review.approved'));

    expect($place->refresh()->status)->toBe(ContentStatus::Published)->and($place->reviewed_by)->toBe($moderator->id);

    Livewire::test(ViewPlace::class, ['record' => $place->id])
        ->assertActionHidden('approve')->assertActionVisible('takeDown')
        ->callAction('takeDown', ['reason' => 'other', 'details' => 'المكان اتقفل.'])
        ->assertHasNoActionErrors();

    expect($place->refresh()->status)->toBe(ContentStatus::Rejected)
        ->and($place->rejection_reason)->toBe('المكان اتقفل.')
        ->and($owner->notifications()->pluck('data')->pluck('type')->all())->toEqualCanonicalizing(['place_approve', 'place_take_down'])
        ->and(Activity::query()->where('log_name', AdminLog::NAME)->where('subject_id', $place->id)->pluck('event')->all())->toBe(['approve', 'take_down']);
});

it('lets data entry neither approve nor reject, and a moderator not edit', function (): void {
    actingAsAdmin(AdminRole::DataEntry);
    $place = Place::factory()->unclaimed()->create();

    Livewire::test(ViewPlace::class, ['record' => $place->id])
        ->assertActionHidden('approve')
        ->assertActionHidden('reject')
        ->assertActionVisible('edit')
        ->assertActionVisible('editHours');
});

it('shows the owner\'s number only to those allowed any account\'s number, logged without it', function (AdminRole $role, bool $allowed): void {
    $admin = actingAsAdmin($role);
    $place = Place::factory()->for(User::factory()->withPhone('01012345678'))->create();
    $page = Livewire::test(ViewPlace::class, ['record' => $place->id]);

    if (! $allowed) {
        $page->assertActionHidden('revealOwnerPhone');

        return;
    }

    $page->callAction('revealOwnerPhone')->assertNotified(__('admin.users.actions.revealed_phone', ['phone' => '01012345678']));
    $entry = Activity::query()->where('event', 'phone_revealed')->sole();
    expect($entry->causer?->is($admin))->toBeTrue()->and(json_encode($entry->toArray()))->not->toContain('1012345678');
})->with([
    'moderator' => [AdminRole::Moderator, true],
    'data entry' => [AdminRole::DataEntry, false],
]);

it('manages a place\'s items on its edit page, through the Actions, logged', function (): void {
    $admin = actingAsAdmin(AdminRole::DataEntry);
    $place = Place::factory()->unclaimed()->create();
    $existing = PlaceItem::factory()->for($place)->create(['name' => 'كرواسون', 'price' => Money::of(15, 'EGP')]);

    Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $place, 'pageClass' => EditPlace::class])
        ->assertCanSeeTableRecords([$existing])
        ->assertSee('15.00')
        ->callAction(TestAction::make('create')->table(), ['name' => 'عيش فينو', 'section' => 'مخبوزات', 'price' => '30.5', 'is_available' => true])
        ->assertHasNoErrors()
        ->callAction(TestAction::make('edit')->table($existing), ['name' => 'كرواسون زبدة', 'price' => null])
        ->assertHasNoErrors();

    $created = PlaceItem::query()->where('name', 'عيش فينو')->sole();
    expect($created->place_id)->toBe($place->id)
        ->and($created->price?->getMinorAmount()->toInt())->toBe(3050)
        ->and($created->section)->toBe('مخبوزات')
        ->and($existing->refresh()->name)->toBe('كرواسون زبدة')
        ->and($existing->price)->toBeNull();

    Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $place, 'pageClass' => EditPlace::class])
        ->callAction(TestAction::make('delete')->table($existing))
        ->assertHasNoErrors();

    expect(PlaceItem::query()->whereKey($existing->id)->exists())->toBeFalse()
        ->and(Activity::query()->where('log_name', AdminLog::NAME)->where('subject_id', $place->id)->orderBy('id')->pluck('event')->all())->toBe(['place_item_created', 'place_item_updated', 'place_item_deleted'])
        ->and(Activity::query()->where('event', 'place_item_created')->sole()->causer?->is($admin))->toBeTrue();
});

it('manages a place\'s offers on its edit page, within the limit', function (): void {
    actingAsAdmin(AdminRole::DataEntry);
    $place = Place::factory()->unclaimed()->create();
    PlaceOffer::factory()->for($place)->count(4)->create(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
    $offer = ['title' => 'خصم ١٠٪', 'starts_at' => '2026-12-04 10:00:00', 'ends_at' => '2026-12-10 22:00:00'];

    Livewire::test(OffersRelationManager::class, ['ownerRecord' => $place, 'pageClass' => EditPlace::class])
        ->callAction(TestAction::make('create')->table(), $offer)
        ->assertHasNoErrors();

    $created = PlaceOffer::query()->where('title', 'خصم ١٠٪')->sole();
    // Typed in Cairo time, stored in UTC.
    expect($created->starts_at->toIso8601ZuluString())->toBe('2026-12-04T08:00:00Z')
        ->and($created->ends_at->toIso8601ZuluString())->toBe('2026-12-10T20:00:00Z');

    Livewire::test(OffersRelationManager::class, ['ownerRecord' => $place, 'pageClass' => EditPlace::class])
        ->callAction(TestAction::make('create')->table(), $offer)
        ->assertNotified(__('errors.too_many_active_offers'));

    expect($place->offers()->count())->toBe(5);
});

it('shows items and offers read-only on a place\'s own page', function (): void {
    actingAsAdmin(AdminRole::DataEntry);
    $place = Place::factory()->published()->create();
    $item = PlaceItem::factory()->for($place)->create();

    Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $place, 'pageClass' => ViewPlace::class])
        ->assertCanSeeTableRecords([$item])
        ->assertActionHidden(TestAction::make('create')->table())
        ->assertActionHidden(TestAction::make('edit')->table($item))
        ->assertActionHidden(TestAction::make('delete')->table($item));

    // An owned place's menu and offers stay read-only whatever page asks for them.
    $offer = PlaceOffer::factory()->for($place)->create();

    Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $place, 'pageClass' => EditPlace::class])
        ->assertActionHidden(TestAction::make('create')->table())
        ->assertActionHidden(TestAction::make('edit')->table($item));
    Livewire::test(OffersRelationManager::class, ['ownerRecord' => $place, 'pageClass' => EditPlace::class])
        ->assertActionHidden(TestAction::make('create')->table())
        ->assertActionHidden(TestAction::make('delete')->table($offer));
});

it('registers أماكن in المراجعة, where an unowned place is flagged', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $unowned = Place::factory()->unclaimed()->create(['name' => 'مخبز بلا مالك']);
    $owned = Place::factory()->create(['name' => 'محل له صاحب']);

    expect(array_keys(resolve(ReviewKinds::class)->for($moderator)))->toBe(['properties', 'providers', 'places', 'used_items']);

    Livewire::withQueryParams(['kind' => 'places'])
        ->test(ReviewQueue::class)
        ->assertCanSeeTableRecords([$unowned, $owned])
        ->assertSee('مخبز بلا مالك')
        ->assertSee(__('admin.review.flags.no_owner'))
        ->callAction(TestAction::make('approve')->table($unowned))
        ->assertHasNoErrors();

    expect($unowned->refresh()->status)->toBe(ContentStatus::Published);

    Livewire::test(PendingReview::class, ['kind' => 'places'])->assertSee('محل له صاحب');
});

it('approves the selected rows at once: one activity entry and one notification per place', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $owner = User::factory()->create();
    $places = Place::factory()->unclaimed()->count(4)->create();
    $owned = Place::factory()->for($owner)->create();
    $left = Place::factory()->unclaimed()->create();
    $selected = [...$places, $owned];

    Livewire::withQueryParams(['kind' => 'places'])
        ->test(ReviewQueue::class)
        ->selectTableRecords($selected)
        ->callAction(TestAction::make('approveSelected')->table()->bulk())
        ->assertHasNoErrors()
        ->assertNotified(__('admin.review.approved_count', ['count' => 5]))
        ->assertCanNotSeeTableRecords($selected)
        ->assertCanSeeTableRecords([$left]);

    $entries = Activity::query()->where('log_name', AdminLog::NAME)->where('event', 'approve')->get();
    expect(Place::query()->where('status', ContentStatus::Published)->count())->toBe(5)
        ->and($left->refresh()->status)->toBe(ContentStatus::PendingReview)
        ->and($entries)->toHaveCount(5)
        ->and($entries->pluck('subject_id')->sort()->values()->all())->toBe(collect($selected)->pluck('id')->sort()->values()->all())
        ->and($entries->every(fn (Activity $entry): bool => $entry->causer_id === $moderator->id))->toBeTrue()
        ->and($owner->notifications()->sole()->data['type'])->toBe('place_approve')
        ->and(DatabaseNotification::query()->count())->toBe(1);
});

it('skips a row someone reviewed meanwhile, and says how many', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    [$one, $two] = Place::factory()->unclaimed()->count(2)->create()->all();

    $queue = Livewire::withQueryParams(['kind' => 'places'])->test(ReviewQueue::class)->selectTableRecords([$one, $two]);
    app(RejectPlace::class)->handle($two, $moderator, 'مكرر.');

    $queue->callAction(TestAction::make('approveSelected')->table()->bulk())->assertHasNoErrors();

    expect($one->refresh()->status)->toBe(ContentStatus::Published)
        ->and($two->refresh()->status)->toBe(ContentStatus::Rejected)
        ->and(Activity::query()->where('event', 'approve')->count())->toBe(1);
});

it('offers bulk approve for every kind of the queue, and not on the dashboard', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $properties = Property::factory()->count(2)->create();

    Livewire::test(ReviewQueue::class)
        ->selectTableRecords($properties)
        ->callAction(TestAction::make('approveSelected')->table()->bulk())
        ->assertHasNoErrors();

    expect(Property::query()->where('status', ContentStatus::Published)->count())->toBe(2)
        ->and(Activity::query()->where('event', 'approve')->count())->toBe(2);

    Place::factory()->unclaimed()->create();
    Livewire::test(PendingReview::class, ['kind' => 'places'])->assertActionDoesNotExist(TestAction::make('approveSelected')->table()->bulk());
});

it('shows طلبات الملكية to those who decide them', function (AdminRole $role, int $status): void {
    actingAsAdmin($role);
    $claim = claimWaiting();

    $this->get(PlaceClaimResource::getUrl('index'))->assertStatus($status);
    $this->get(PlaceClaimResource::getUrl('view', ['record' => $claim]))->assertStatus($status);
})->with([
    'super_admin' => [AdminRole::SuperAdmin, 200],
    'moderator' => [AdminRole::Moderator, 200],
    'data_entry' => [AdminRole::DataEntry, 403],
    'sales' => [AdminRole::Sales, 403],
]);

it('lists the claims waiting, oldest first, with a count, and every claim on its own tab', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $newer = claimWaiting();
    $this->travel(-2)->days();
    $older = PlaceClaim::factory()->create();
    $this->travelBack();
    $decided = PlaceClaim::factory()->rejected()->create();

    Livewire::test(ListPlaceClaims::class)
        ->assertSet('activeTab', 'waiting')
        ->assertCanSeeTableRecords([$older, $newer], inOrder: true)
        ->assertCanNotSeeTableRecords([$decided])
        ->assertSee('صيدلية الحياة')
        ->assertSee('منى السيد')
        ->set('activeTab', 'all')
        ->assertCanSeeTableRecords([$older, $newer, $decided]);

    expect(PlaceClaimResource::getNavigationBadge())->toBe('2')
        ->and(PlaceClaimResource::canCreate())->toBeFalse()
        ->and(array_keys(PlaceClaimResource::getPages()))->toBe(['index', 'view']);
});

it('shows a claim\'s page with the claimant masked and nothing of the proof but its count', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $claim = claimWaiting(null, User::factory()->withPhone('01055512345')->create(['name' => 'منى السيد']));

    $this->get(PlaceClaimResource::getUrl('view', ['record' => $claim]))
        ->assertOk()
        ->assertSee('صيدلية الحياة')
        ->assertSee('منى السيد')
        ->assertSee('أنا صاحبة الصيدلية ومعايا السجل التجاري.')
        ->assertSee('010*****345')
        ->assertDontSee('01055512345')
        ->assertSee(__('admin.place_claims.proof_help'));
});

it('opens a proof image through a signed link made on the click, logged, never another claim\'s', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $claim = claimWaiting();
    $other = claimWaiting();
    $proof = $claim->getMedia(PlaceClaim::PROOF)->first();
    $foreign = $other->getMedia(PlaceClaim::PROOF)->first();

    Livewire::test(ViewPlaceClaim::class, ['record' => $claim->id])
        ->callAction('openProof', ['proof' => $proof->id])
        ->assertHasNoActionErrors();

    $entry = Activity::query()->where('event', 'viewed_private_media')->sole();
    expect($entry->causer?->is($moderator))->toBeTrue()
        ->and($entry->subject_id)->toBe($proof->id);

    Livewire::test(ViewPlaceClaim::class, ['record' => $claim->id])
        ->callAction('openProof', ['proof' => $foreign->id])
        ->assertHasActionErrors(['proof']);

    expect(Activity::query()->where('event', 'viewed_private_media')->count())->toBe(1)
        ->and(Media::query()->where('collection_name', PlaceClaim::PROOF)->count())->toBe(4);
});

it('approves a claim: the place gets its owner, who is told', function (): void {
    $moderator = actingAsAdmin(AdminRole::Moderator);
    $claim = claimWaiting();

    Livewire::test(ViewPlaceClaim::class, ['record' => $claim->id])
        ->callAction('approve')
        ->assertNotified(__('admin.place_claims.approved'))
        ->assertActionHidden('approve')
        ->assertActionHidden('reject');

    expect($claim->refresh()->status)->toBe(ClaimStatus::Approved)
        ->and($claim->decided_by)->toBe($moderator->id)
        ->and($claim->place->user_id)->toBe($claim->user_id)
        ->and($claim->user->notifications()->sole()->data['type'])->toBe('place_claim_approved')
        ->and(Activity::query()->where('event', 'place_claim_approved')->sole()->causer?->is($moderator))->toBeTrue();
});

it('rejects a claim with a listed reason in the claimant\'s language, or free text', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $english = claimWaiting(null, User::factory()->withPhone()->create(['locale' => 'en']));
    $arabic = claimWaiting();

    Livewire::test(ViewPlaceClaim::class, ['record' => $english->id])
        ->callAction('reject', ['reason' => 'unclear_proof', 'details' => 'Send the register.'])
        ->assertHasNoActionErrors()
        ->assertNotified(__('admin.place_claims.rejected'));
    Livewire::test(ViewPlaceClaim::class, ['record' => $arabic->id])
        ->callAction('reject', ['reason' => 'other'])
        ->assertHasActionErrors(['details']);
    Livewire::test(ViewPlaceClaim::class, ['record' => $arabic->id])
        ->callAction('reject', ['reason' => 'other', 'details' => 'الاسم مش مطابق.'])
        ->assertHasNoActionErrors();

    expect($english->refresh()->rejection_reason)->toBe('The proof photo is not clear. Send the register.')
        ->and($english->place->user_id)->toBeNull()
        ->and($arabic->refresh()->rejection_reason)->toBe('الاسم مش مطابق.')
        ->and($english->user->notifications()->sole()->data['reason'])->toBe('The proof photo is not clear. Send the register.');
});

it('tells the moderator when the place got an owner meanwhile', function (): void {
    actingAsAdmin(AdminRole::Moderator);
    $claim = claimWaiting();
    $claim->place->forceFill(['user_id' => User::factory()->create()->id])->save();

    Livewire::test(ViewPlaceClaim::class, ['record' => $claim->id])
        ->callAction('approve')
        ->assertNotified(__('admin.place_claims.place_owned'));

    expect($claim->refresh()->status)->toBe(ClaimStatus::Pending);
});

it('edits the places\' limit on إعدادات الأماكن, super admins only, logged', function (): void {
    $admin = actingAsAdmin();
    $this->get(PlaceSettings::getUrl())->assertOk();

    Livewire::test(PlaceSettings::class)
        ->assertSchemaStateSet(['active_offers_per_place' => 5])
        ->fillForm(['active_offers_per_place' => 8])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(resolve(PlaceLimits::class)->active_offers_per_place)->toBe(8);

    $entry = Activity::query()->where('event', AdminLog::SETTINGS_UPDATED)->sole();
    expect($entry->causer?->is($admin))->toBeTrue()
        ->and($entry->attribute_changes?->toArray())->toBe(['old' => ['active_offers_per_place' => 5], 'attributes' => ['active_offers_per_place' => 8]]);

    Livewire::test(ActivityLog::class)->assertTableColumnFormattedStateSet('subject_type', 'إعدادات الأماكن', $entry);
});

it('keeps إعدادات الأماكن from the other roles', function (AdminRole $role): void {
    actingAsAdmin($role);

    $this->get(PlaceSettings::getUrl())->assertForbidden();
})->with([AdminRole::Moderator, AdminRole::Sales, AdminRole::DataEntry]);

it('writes numbers in Western digits on a place\'s screens', function (): void {
    actingAsAdmin();
    $place = Place::factory()->unclaimed()->published()->create();
    PlaceItem::factory()->for($place)->create(['price' => Money::of('1250.50', 'EGP')]);

    $html = Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $place, 'pageClass' => ViewPlace::class])->html();

    expect($html)->toContain('1,250.50')->and(Str::match('/[٠-٩]/u', $html))->toBe('');
});
