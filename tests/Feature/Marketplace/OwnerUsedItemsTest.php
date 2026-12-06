<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Actions\CreateUsedItem;
use App\Domains\Marketplace\Data\NewUsedItem;
use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Marketplace\Settings\MarketplaceSettings;
use App\Domains\Media\Actions\StoreUpload;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Models\PendingUpload;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Exceptions\TooManyActiveListings;
use App\Domains\Moderation\Exceptions\TooManyNewListings;
use App\Domains\Moderation\Support\ContentLog;
use App\Domains\RealEstate\Models\Property;
use App\Support\Geo\Point;
use Brick\Money\Money;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Images;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->district = District::factory()->for(City::factory())->create();
    $this->seller = User::factory()->withPhone()->create();
    Sanctum::actingAs($this->seller);
});

/**
 * @return list<string> ids of new pending uploads
 */
function itemUploads(User $user, int $count): array
{
    return array_map(fn (): string => app(StoreUpload::class)->handle($user, Images::file(Images::jpeg()))->id, range(1, $count));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function newItem(array $overrides = []): array
{
    return [
        'category' => 'appliances',
        'title' => 'غسالة توشيبا 7 كيلو',
        'description' => 'مستعملة سنتين، شغالة كويس ومعاها الضمان.',
        'price' => '4500.50',
        'negotiable' => true,
        'condition' => 'good',
        'district_id' => test()->district->id,
        'lat' => 30.370512,
        'lng' => 30.508531,
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $attributes
 */
function ownItem(ContentStatus $status = ContentStatus::Published, array $attributes = []): UsedItem
{
    return UsedItem::factory()->for(test()->seller)->inStatus($status)->create([
        'district_id' => test()->district->id,
        'city_id' => test()->district->city_id,
        'location' => new Point(30.37, 30.51),
        ...$attributes,
    ]);
}

/**
 * An item of the seller's with this many photos, in this status.
 */
function ownItemWithPhotos(ContentStatus $status, int $photos): UsedItem
{
    $item = ownItem(ContentStatus::Draft);
    test()->patchJson("/api/v1/used-items/{$item->id}", ['photos' => itemUploads(test()->seller, $photos)])->assertOk();
    $item->forceFill(['status' => $status])->save();

    return $item->refresh();
}

it('lists an item as a draft, with its photos in order and the exact pin', function (): void {
    $uploads = itemUploads($this->seller, 2);
    $mediaIds = array_map(fn (string $id): ?string => PendingUpload::query()->findOrFail($id)->file()?->id, $uploads);

    $response = $this->postJson('/api/v1/used-items', newItem(['photos' => [$uploads[1], $uploads[0]]]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.category', 'appliances')
        ->assertJsonPath('data.condition', 'good')
        ->assertJsonPath('data.negotiable', true)
        ->assertJsonPath('data.price', ['amount' => '4500.50', 'currency' => 'EGP'])
        ->assertJsonPath('data.location', ['lat' => 30.370512, 'lng' => 30.508531, 'exact' => true])
        ->assertJsonPath('data.allowed_actions', ['submit', 'archive']);

    $item = UsedItem::query()->sole();

    expect($response->json('data.photos.*.id'))->toBe([$mediaIds[1], $mediaIds[0]])
        ->and($item->user_id)->toBe($this->seller->id)
        ->and($item->city_id)->toBe($this->district->city_id)
        ->and($item->price?->isEqualTo(Money::of('4500.50', 'EGP')))->toBeTrue()
        ->and($item->search_text)->not->toBe('')
        ->and(PendingUpload::query()->count())->toBe(0);
});

it('sends it straight to review with submit, never to the public', function (): void {
    $this->postJson('/api/v1/used-items', newItem(['submit' => true]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending_review')
        ->assertJsonPath('data.allowed_actions', ['archive']);

    $this->getJson('/api/v1/used-items')->assertJsonCount(0, 'data');
});

it('lists an item without a pin: a district is enough', function (): void {
    $this->postJson('/api/v1/used-items', newItem(['lat' => null, 'lng' => null]))
        ->assertCreated()
        ->assertJsonPath('data.location', null);

    $this->postJson('/api/v1/used-items', array_diff_key(newItem(), ['lat' => 0, 'lng' => 0, 'negotiable' => 0]))
        ->assertCreated()
        ->assertJsonPath('data.location', null)
        ->assertJsonPath('data.negotiable', false);
});

it('never lets a resident set a status, a seller or the view count', function (): void {
    $someoneElse = User::factory()->create();

    $this->postJson('/api/v1/used-items', newItem(['status' => 'published', 'user_id' => $someoneElse->id, 'views_count' => 9000, 'published_at' => '2026-01-01']))
        ->assertCreated();

    expect(UsedItem::query()->sole()->only(['status', 'user_id', 'views_count', 'published_at']))
        ->toBe(['status' => ContentStatus::Draft, 'user_id' => $this->seller->id, 'views_count' => 0, 'published_at' => null]);
});

it('asks for a confirmed number before selling', function (): void {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/used-items', newItem())
        ->assertForbidden()
        ->assertJsonPath('code', 'phone_required');

    expect(UsedItem::query()->count())->toBe(0);
});

it('checks the item with Arabic field names', function (array $overrides, string $field, string $message): void {
    $this->postJson('/api/v1/used-items', newItem($overrides))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonPath("errors.{$field}.0", $message);
})->with([
    'no category' => [['category' => null], 'category', 'حقل القسم مطلوب.'],
    'an unknown condition' => [['condition' => 'broken'], 'condition', 'قيمة حقل الحالة غير موجودة في قائمة القيم المسموح بها.'],
    'a price with three decimals' => [['price' => '10.505'], 'price', 'يجب أن يحتوي الحقل السعر على 0-2 منزلة/منازل عشرية.'],
    'a pin with one coordinate' => [['lng' => null], 'lng', 'حقل خط الطول مطلوب إذا توفّر خط العرض.'],
    'an unknown district' => [['district_id' => '019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d'], 'district_id', 'قيمة الحقل المنطقة غير موجودة.'],
]);

it('keeps to the account\'s limits: 20 open items, 10 new a day', function (): void {
    Date::setTestNow('2026-12-06 09:00:00');
    UsedItem::factory()->for($this->seller)->count(19)->inStatus(ContentStatus::Published)->create(['created_at' => '2026-12-01 09:00:00']);
    UsedItem::factory()->for($this->seller)->count(8)->inStatus(ContentStatus::Sold)->create(['created_at' => '2026-12-06 08:00:00']);
    UsedItem::factory()->for($this->seller)->inStatus(ContentStatus::Archived)->create(['created_at' => '2026-12-06 08:00:00']);

    $this->postJson('/api/v1/used-items', newItem())->assertCreated();
    $this->postJson('/api/v1/used-items', newItem())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'too_many_active_listings')
        ->assertJsonPath('errors.limit', 20);

    UsedItem::query()->whereBelongsTo($this->seller)->where('status', ContentStatus::Published)->limit(5)->get()
        ->each(fn (UsedItem $item) => $item->forceFill(['status' => ContentStatus::Archived])->save());

    // Ten created in the last 24 hours: the new one, eight sold and one archived.
    $this->postJson('/api/v1/used-items', newItem())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'too_many_new_listings')
        ->assertJsonPath('errors.limit', 10);

    Date::setTestNow('2026-12-07 09:00:01');
    $this->postJson('/api/v1/used-items', newItem())->assertCreated();
});

it('reads the limits from the settings an admin tunes', function (): void {
    $data = new NewUsedItem(
        category: UsedItemCategory::Books,
        title: 'كتب تالتة ثانوي علمي',
        description: 'الكتب كلها بحالة كويسة.',
        price: Money::of(300, 'EGP'),
        negotiable: false,
        condition: ItemCondition::Good,
        districtId: $this->district->id,
        location: null,
        photos: [],
        submit: false,
    );
    $prohibited = [['name_ar' => 'أسلحة', 'name_en' => 'Weapons']];

    MarketplaceSettings::fake(['active_items_per_account' => 1, 'new_items_per_day' => 5, 'prohibited_items' => $prohibited]);
    ownItem(ContentStatus::Rejected);
    expect(fn () => app(CreateUsedItem::class)->handle($this->seller, $data))->toThrow(TooManyActiveListings::class);

    MarketplaceSettings::fake(['active_items_per_account' => 5, 'new_items_per_day' => 1, 'prohibited_items' => $prohibited]);
    expect(fn () => app(CreateUsedItem::class)->handle($this->seller, $data))->toThrow(TooManyNewListings::class);

    MarketplaceSettings::fake(['active_items_per_account' => 5, 'new_items_per_day' => 5, 'prohibited_items' => $prohibited]);
    expect(app(CreateUsedItem::class)->handle($this->seller, $data)->status)->toBe(ContentStatus::Draft);
});

it('does not count a property against the items\' limit, nor an item against the properties\'', function (): void {
    MarketplaceSettings::fake(['active_items_per_account' => 1, 'new_items_per_day' => 1, 'prohibited_items' => []]);
    Property::factory()->for($this->seller)->count(3)->published()->create();

    $this->postJson('/api/v1/used-items', newItem())->assertCreated();
});

it('takes 10 photos at most, and refuses someone else\'s uploads, creating nothing', function (): void {
    $this->postJson('/api/v1/used-items', newItem(['photos' => itemUploads($this->seller, 11)]))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'too_many_files')
        ->assertJsonPath('errors.limit', 10);

    $this->postJson('/api/v1/used-items', newItem(['photos' => itemUploads(User::factory()->create(), 1)]))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'upload_not_available');

    expect(UsedItem::query()->count())->toBe(0);
});

it('keeps a published item public when the price or "negotiable" changes', function (array $changes): void {
    $item = ownItem(attributes: ['negotiable' => false]);

    $this->patchJson("/api/v1/used-items/{$item->id}", $changes)
        ->assertOk()
        ->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.changed_since_review', false);

    $this->getJson('/api/v1/used-items')->assertJsonPath('data.0.id', $item->id);
    expect(Activity::query()->count())->toBe(0);
})->with([
    'the price' => [['price' => '7000']],
    'negotiable' => [['negotiable' => true]],
    'both' => [['price' => '7000.25', 'negotiable' => true]],
]);

it('sends a published item back to review after any other change, hidden until approved', function (Closure $changes): void {
    $item = ownItem(attributes: ['category' => UsedItemCategory::Furniture, 'condition' => ItemCondition::Good]);
    $first = $item->published_at?->toIso8601ZuluString();

    $this->patchJson("/api/v1/used-items/{$item->id}", $changes())
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_review')
        ->assertJsonPath('data.published_at', $first);

    $this->getJson('/api/v1/used-items')->assertJsonCount(0, 'data');

    $entry = Activity::query()->where('log_name', ContentLog::NAME)->sole();
    expect($entry->event)->toBe('edit')
        ->and($entry->attribute_changes?->toArray())->toBe(['old' => ['status' => 'published'], 'attributes' => ['status' => 'pending_review']]);
})->with([
    'the title' => [fn (): array => ['title' => 'غسالة توشيبا بالضمان']],
    'the price and the description' => [fn (): array => ['price' => '7000', 'description' => 'اتغيّر الموتور السنة دي.']],
    'the category' => [fn (): array => ['category' => 'kids']],
    'the condition' => [fn (): array => ['condition' => 'like_new']],
    'the pin' => [fn (): array => ['lat' => 30.38, 'lng' => 30.51]],
    'the pin removed' => [fn (): array => ['lat' => null, 'lng' => null]],
    'the district' => [fn (): array => ['district_id' => District::factory()->create()->id]],
]);

it('takes a pin whole or not at all on edit', function (): void {
    $item = ownItem(ContentStatus::Draft);

    $this->patchJson("/api/v1/used-items/{$item->id}", ['lat' => 30.38])->assertUnprocessable()->assertJsonValidationErrors('lng');
    $this->patchJson("/api/v1/used-items/{$item->id}", ['lat' => null, 'lng' => 30.51])->assertUnprocessable()->assertJsonValidationErrors('lat');
    $this->patchJson("/api/v1/used-items/{$item->id}", ['lat' => 30.38, 'lng' => 30.52])->assertOk()->assertJsonPath('data.location', ['lat' => 30.38, 'lng' => 30.52, 'exact' => true]);
    $this->patchJson("/api/v1/used-items/{$item->id}", ['lat' => null, 'lng' => null])->assertOk()->assertJsonPath('data.location', null);
});

it('follows a new district to its city', function (): void {
    $item = ownItem(ContentStatus::Draft);
    $elsewhere = District::factory()->for(City::factory())->create();

    $this->patchJson("/api/v1/used-items/{$item->id}", ['district_id' => $elsewhere->id])->assertOk();

    expect($item->refresh()->city_id)->toBe($elsewhere->city_id);
});

it('sends it back to review for a new photo, not for removing or reordering', function (): void {
    $item = ownItemWithPhotos(ContentStatus::Published, 3);
    $held = $item->getMedia('photos')->pluck('id')->all();

    $this->patchJson("/api/v1/used-items/{$item->id}", ['photos' => [$held[2], $held[0]]])
        ->assertOk()
        ->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.photos.*.id', [$held[2], $held[0]]);

    expect(Media::query()->whereKey($held[1])->exists())->toBeFalse();

    [$new] = itemUploads($this->seller, 1);
    $newMedia = PendingUpload::query()->findOrFail($new)->file()?->id;

    $this->patchJson("/api/v1/used-items/{$item->id}", ['photos' => [$new, $held[2], $held[0]]])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_review')
        ->assertJsonPath('data.photos.*.id', [$newMedia, $held[2], $held[0]]);
});

it('marks a paused item changed, so resuming it goes through review', function (): void {
    $item = ownItem(ContentStatus::Paused);

    $this->patchJson("/api/v1/used-items/{$item->id}", ['title' => 'غسالة بعد الصيانة'])
        ->assertOk()
        ->assertJsonPath('data.status', 'paused')
        ->assertJsonPath('data.changed_since_review', true);

    $this->postJson("/api/v1/used-items/{$item->id}/resume")
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_review');
});

it('lets a rejected item be submitted again after any edit, the price included', function (): void {
    $item = ownItem(ContentStatus::Rejected);

    $this->postJson("/api/v1/used-items/{$item->id}/submit")
        ->assertConflict()
        ->assertJsonPath('code', 'action_not_allowed')
        ->assertJsonPath('errors.allowed_actions', ['archive']);

    $this->patchJson("/api/v1/used-items/{$item->id}", ['price' => '5000'])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.allowed_actions', ['submit', 'archive']);

    $this->postJson("/api/v1/used-items/{$item->id}/submit")->assertOk()->assertJsonPath('data.status', 'pending_review');
});

it('changes nothing and logs nothing when the edit sends the same values', function (): void {
    $item = ownItem();

    $this->patchJson("/api/v1/used-items/{$item->id}", ['title' => $item->title, 'category' => $item->category->value])
        ->assertOk()
        ->assertJsonPath('data.status', 'published');

    expect(Activity::query()->count())->toBe(0);
});

it('does not let a field an item must have be emptied', function (string $field): void {
    $item = ownItem(ContentStatus::Draft);

    $this->patchJson("/api/v1/used-items/{$item->id}", [$field => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with(['category', 'title', 'description', 'price', 'condition', 'district_id']);

// A sold or archived item is history: nothing of it changes, by any route, its photos included.

it('does not edit a field of what is sold or archived', function (ContentStatus $status): void {
    $item = ownItem($status);
    $before = $item->only(['title', 'price', 'negotiable', 'status']);

    foreach ([['price' => '1'], ['negotiable' => ! $item->negotiable], ['title' => 'عنوان جديد خالص'], ['lat' => null, 'lng' => null]] as $changes) {
        $this->patchJson("/api/v1/used-items/{$item->id}", $changes)
            ->assertConflict()
            ->assertJsonPath('code', 'not_editable');
    }

    expect($item->refresh()->only(['title', 'price', 'negotiable', 'status']))->toEqual($before)
        ->and(Activity::query()->count())->toBe(0);
})->with([ContentStatus::Sold, ContentStatus::Archived]);

it('does not add, remove or reorder a photo of what is sold or archived, and keeps the files', function (ContentStatus $status): void {
    $item = ownItemWithPhotos($status, 2);
    $held = $item->getMedia('photos')->pluck('id')->all();
    $files = [...Storage::disk('public')->allFiles(), ...Storage::disk('local')->allFiles()];
    [$new] = itemUploads($this->seller, 1);

    $attempts = [
        'adding' => [$held[0], $held[1], $new],
        'removing one' => [$held[0]],
        'removing all' => [],
        'reordering' => [$held[1], $held[0]],
    ];

    foreach ($attempts as $photos) {
        $this->patchJson("/api/v1/used-items/{$item->id}", ['photos' => $photos])
            ->assertConflict()
            ->assertJsonPath('code', 'not_editable');
    }

    expect($item->refresh()->getMedia('photos')->pluck('id')->all())->toBe($held)
        ->and(array_values(array_diff($files, [...Storage::disk('public')->allFiles(), ...Storage::disk('local')->allFiles()])))->toBe([])
        // The upload it tried to add is still the seller's to use elsewhere.
        ->and(PendingUpload::query()->whereKey($new)->exists())->toBeTrue();
})->with([ContentStatus::Sold, ContentStatus::Archived]);

it('does not move what is sold or archived, by any of the seller\'s endpoints', function (ContentStatus $status): void {
    $item = ownItem($status);

    foreach (['submit', 'pause', 'resume', 'sold', 'archive'] as $move) {
        $this->postJson("/api/v1/used-items/{$item->id}/{$move}")
            ->assertConflict()
            ->assertJsonPath('code', 'action_not_allowed')
            ->assertJsonPath('errors.allowed_actions', []);
    }

    $this->getJson('/api/v1/me/used-items')
        ->assertJsonPath('data.0.status', $status->value)
        ->assertJsonPath('data.0.editable', false)
        ->assertJsonPath('data.0.allowed_actions', []);

    expect($item->refresh()->status)->toBe($status)
        ->and(Activity::query()->count())->toBe(0);
})->with([ContentStatus::Sold, ContentStatus::Archived]);

it('moves the seller\'s item through each endpoint; sold is the only sale ending', function (): void {
    $draft = ownItem(ContentStatus::Draft);
    $this->postJson("/api/v1/used-items/{$draft->id}/submit")->assertOk()->assertJsonPath('data.status', 'pending_review');

    $published = ownItem();
    $this->postJson("/api/v1/used-items/{$published->id}/pause")->assertOk()->assertJsonPath('data.status', 'paused')->assertJsonPath('data.allowed_actions', ['resume', 'mark_sold', 'archive']);
    $this->postJson("/api/v1/used-items/{$published->id}/resume")->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.allowed_actions', ['pause', 'mark_sold', 'archive']);
    $this->postJson("/api/v1/used-items/{$published->id}/sold")->assertOk()->assertJsonPath('data.status', 'sold')->assertJsonPath('data.editable', false)->assertJsonPath('data.allowed_actions', []);

    // There is no "rented" for an item.
    $this->postJson("/api/v1/used-items/{$published->id}/rented")->assertNotFound();

    $this->postJson("/api/v1/used-items/{$draft->id}/archive")->assertOk()->assertJsonPath('data.status', 'archived')->assertJsonPath('data.allowed_actions', []);
    $this->postJson("/api/v1/used-items/{$draft->id}/sold")->assertConflict()->assertJsonPath('code', 'action_not_allowed');
});

it('takes a sold item off the public list and keeps it in the seller\'s own', function (): void {
    $item = ownItem();
    $this->getJson('/api/v1/used-items')->assertJsonPath('data.0.id', $item->id);

    $this->postJson("/api/v1/used-items/{$item->id}/sold")->assertOk();

    $this->getJson('/api/v1/used-items')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/me/used-items')->assertJsonPath('data.0.id', $item->id)->assertJsonPath('data.0.status', 'sold');
});

it('lists the seller\'s own items in every status, with the reason and what comes next', function (): void {
    $rejected = ownItem(ContentStatus::Rejected, ['rejection_reason' => 'الصور مش واضحة.']);
    $published = ownItem(ContentStatus::Published);
    $sold = ownItem(ContentStatus::Sold);
    UsedItem::factory()->published()->create();

    $response = $this->getJson('/api/v1/me/used-items')->assertOk();

    expect($response->json('data.*.id'))->toBe([$sold->id, $published->id, $rejected->id])
        ->and($response->json('data.2.rejection_reason'))->toBe('الصور مش واضحة.')
        ->and($response->json('data.1.allowed_actions'))->toBe(['pause', 'mark_sold', 'archive'])
        ->and($response->json('data.1.location.exact'))->toBeTrue()
        ->and($response->json('data.2.allowed_actions'))->toBe(['archive'])
        ->and($response->json('data.0.allowed_actions'))->toBe([]);
});
