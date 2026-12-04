<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\StoreUpload;
use App\Domains\Media\Models\Media;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Actions\CreatePlaceOffer;
use App\Domains\Places\Data\PlaceOfferData;
use App\Domains\Places\Exceptions\TooManyActiveOffers;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceItem;
use App\Domains\Places\Models\PlaceOffer;
use App\Domains\Places\Settings\PlaceSettings;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Spatie\LaravelData\Optional;
use Tests\Support\Images;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->owner = User::factory()->withPhone()->create();
    $this->place = Place::factory()->for($this->owner)->published()->create();
    Sanctum::actingAs($this->owner);
    $this->travelTo(CarbonImmutable::parse('2026-12-04 11:00:00', 'UTC'));
});

function itemUpload(User $user): string
{
    return app(StoreUpload::class)->handle($user, Images::file(Images::jpeg()))->id;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function newOffer(array $overrides = []): array
{
    return ['title' => 'خصم ١٠٪ على كل الطلبات', 'starts_at' => '2026-12-04T08:00:00Z', 'ends_at' => '2026-12-11T20:00:00Z', ...$overrides];
}

it('adds items last in the owner\'s order, with money as text and an optional photo, without a review', function (): void {
    $first = $this->postJson("/api/v1/places/{$this->place->id}/items", ['name' => 'طبق كشري كبير', 'section' => 'الأطباق', 'price' => '40.5', 'photo' => itemUpload($this->owner)])
        ->assertCreated()
        ->assertJsonPath('data.name', 'طبق كشري كبير')
        ->assertJsonPath('data.section', 'الأطباق')
        ->assertJsonPath('data.price', ['amount' => '40.50', 'currency' => 'EGP'])
        ->assertJsonPath('data.is_available', true);
    $second = $this->postJson("/api/v1/places/{$this->place->id}/items", ['name' => 'مستلزمات أطفال', 'is_available' => false])
        ->assertCreated()
        ->assertJsonPath('data.price', null)
        ->assertJsonPath('data.photo', null)
        ->assertJsonPath('data.is_available', false);

    expect($first->json('data.photo.thumb_url'))->toBeString()
        ->and(PlaceItem::query()->orderBy('sort_order')->pluck('id')->all())->toBe([$first->json('data.id'), $second->json('data.id')])
        ->and(PlaceItem::query()->findOrFail($first->json('data.id'))->price?->getMinorAmount()->toInt())->toBe(4050)
        ->and($this->place->refresh()->status)->toBe(ContentStatus::Published)
        ->and(Activity::query()->count())->toBe(0);
});

it('edits an item: only what is sent, the photo replaced or removed', function (): void {
    $item = PlaceItem::factory()->for($this->place)->create(['name' => 'كشري', 'section' => 'الأطباق', 'price' => Money::of(40, 'EGP')]);
    $path = "/api/v1/places/{$this->place->id}/items/{$item->id}";

    $this->patchJson($path, ['is_available' => false])->assertOk()->assertJsonPath('data.is_available', false)->assertJsonPath('data.name', 'كشري')->assertJsonPath('data.price.amount', '40.00');
    $this->patchJson($path, ['price' => null, 'section' => null])->assertOk()->assertJsonPath('data.price', null)->assertJsonPath('data.section', null);
    $this->patchJson($path, ['price' => '55'])->assertOk()->assertJsonPath('data.price.amount', '55.00');

    $photo = $this->patchJson($path, ['photo' => itemUpload($this->owner)])->assertOk()->json('data.photo.id');
    expect($photo)->toBeString();
    $this->patchJson($path, ['photo' => $photo, 'name' => 'كشري كبير'])->assertOk()->assertJsonPath('data.photo.id', $photo);
    $replaced = $this->patchJson($path, ['photo' => itemUpload($this->owner)])->assertOk()->json('data.photo.id');
    expect($replaced)->not->toBe($photo)->and(Media::query()->whereKey($photo)->exists())->toBeFalse();
    $this->patchJson($path, ['photo' => null])->assertOk()->assertJsonPath('data.photo', null);

    expect($this->place->refresh()->status)->toBe(ContentStatus::Published);
});

it('refuses an invalid item', function (array $body, string $field): void {
    $this->postJson("/api/v1/places/{$this->place->id}/items", $body)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'no name' => [['price' => '10'], 'name'],
    'a price of zero' => [['name' => 'شاي', 'price' => '0'], 'price'],
    'a price with three decimals' => [['name' => 'شاي', 'price' => '10.123'], 'price'],
    'a long section' => [['name' => 'شاي', 'section' => str_repeat('ا', 61)], 'section'],
]);

it('reorders the items, leaving the ones not named after the ones named', function (): void {
    [$one, $two, $three] = [1, 2, 3];
    $items = collect([$one, $two, $three])->map(fn (int $order): PlaceItem => PlaceItem::factory()->for($this->place)->create(['sort_order' => $order]));
    $foreign = PlaceItem::factory()->create();

    $this->putJson("/api/v1/places/{$this->place->id}/items/order", ['items' => [$items[2]->id, $foreign->id, $items[0]->id]])
        ->assertOk()
        ->assertJsonPath('data.*.id', [$items[2]->id, $items[0]->id, $items[1]->id]);

    expect($foreign->refresh()->place_id)->not->toBe($this->place->id);
    $this->putJson("/api/v1/places/{$this->place->id}/items/order", ['items' => []])->assertUnprocessable();
    $this->putJson("/api/v1/places/{$this->place->id}/items/order", ['items' => ['x']])->assertUnprocessable();
});

it('deletes an item with its photo', function (): void {
    $item = PlaceItem::factory()->for($this->place)->create();
    $photo = $this->patchJson("/api/v1/places/{$this->place->id}/items/{$item->id}", ['photo' => itemUpload($this->owner)])->json('data.photo.id');

    $this->deleteJson("/api/v1/places/{$this->place->id}/items/{$item->id}")->assertNoContent();

    expect(PlaceItem::query()->count())->toBe(0)->and(Media::query()->whereKey($photo)->exists())->toBeFalse();
    $this->deleteJson("/api/v1/places/{$this->place->id}/items/{$item->id}")->assertNotFound();
});

it('answers 404 for an item or an offer asked for under another place, even the owner\'s own', function (): void {
    $other = Place::factory()->for($this->owner)->published()->create();
    $item = PlaceItem::factory()->for($other)->create();
    $offer = PlaceOffer::factory()->for($other)->create();

    $this->patchJson("/api/v1/places/{$this->place->id}/items/{$item->id}", ['name' => 'تاني'])->assertNotFound();
    $this->deleteJson("/api/v1/places/{$this->place->id}/items/{$item->id}")->assertNotFound();
    $this->patchJson("/api/v1/places/{$this->place->id}/offers/{$offer->id}", ['title' => 'تاني'])->assertNotFound();
    $this->deleteJson("/api/v1/places/{$this->place->id}/offers/{$offer->id}")->assertNotFound();
    $this->patchJson("/api/v1/places/{$this->place->id}/items/not-an-id", ['name' => 'تاني'])->assertNotFound();

    expect($item->refresh()->name)->not->toBe('تاني')->and($offer->refresh()->title)->not->toBe('تاني');
});

it('stops at the limit of items a place may hold', function (): void {
    PlaceItem::factory()->for($this->place)->count(Place::MAX_ITEMS)->create();

    $this->postJson("/api/v1/places/{$this->place->id}/items", ['name' => 'واحد زيادة'])
        ->assertUnprocessable()->assertJsonPath('code', 'too_many_items')->assertJsonPath('errors.limit', Place::MAX_ITEMS);
});

it('adds an offer with its window in UTC and an optional photo, without a review', function (): void {
    $response = $this->postJson("/api/v1/places/{$this->place->id}/offers", newOffer(['description' => 'لمدة أسبوع.', 'starts_at' => '2026-12-04T10:00:00+02:00', 'photo' => itemUpload($this->owner)]))
        ->assertCreated()
        ->assertJsonPath('data.title', 'خصم ١٠٪ على كل الطلبات')
        ->assertJsonPath('data.description', 'لمدة أسبوع.')
        ->assertJsonPath('data.starts_at', '2026-12-04T08:00:00Z')
        ->assertJsonPath('data.ends_at', '2026-12-11T20:00:00Z');

    expect($response->json('data.photo.thumb_url'))->toBeString()
        ->and($this->place->refresh()->status)->toBe(ContentStatus::Published);

    $this->getJson("/api/v1/places/{$this->place->id}")->assertJsonPath('data.has_offers', true)->assertJsonPath('data.offers.0.id', $response->json('data.id'));
});

it('refuses an invalid offer', function (array $overrides, string $field): void {
    $this->postJson("/api/v1/places/{$this->place->id}/offers", newOffer($overrides))->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(PlaceOffer::query()->count())->toBe(0);
})->with([
    'no title' => [['title' => ''], 'title'],
    'no start' => [['starts_at' => null], 'starts_at'],
    'an end before the start' => [['ends_at' => '2026-12-04T07:00:00Z'], 'ends_at'],
    'an end in the past' => [['starts_at' => '2026-12-01T08:00:00Z', 'ends_at' => '2026-12-03T08:00:00Z'], 'ends_at'],
    'a date that is not one' => [['ends_at' => 'بكرة'], 'ends_at'],
]);

it('allows 5 offers that have not ended, running or still to start, and frees a place when one ends', function (): void {
    PlaceOffer::factory()->for($this->place)->count(3)->create(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
    PlaceOffer::factory()->for($this->place)->create(['starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(3)]);
    $ended = PlaceOffer::factory()->for($this->place)->create(['starts_at' => now()->subDays(5), 'ends_at' => now()->subDay()]);

    $fifth = $this->postJson("/api/v1/places/{$this->place->id}/offers", newOffer())->assertCreated()->json('data.id');
    $this->postJson("/api/v1/places/{$this->place->id}/offers", newOffer())
        ->assertUnprocessable()->assertJsonPath('code', 'too_many_active_offers')->assertJsonPath('errors.limit', 5);

    // Bringing an ended offer back counts too.
    $this->patchJson("/api/v1/places/{$this->place->id}/offers/{$ended->id}", ['ends_at' => now()->addDay()->toIso8601String()])
        ->assertUnprocessable()->assertJsonPath('code', 'too_many_active_offers');

    // Ending one now frees a place.
    $this->patchJson("/api/v1/places/{$this->place->id}/offers/{$fifth}", ['ends_at' => now()->toIso8601String()])->assertOk();
    $this->postJson("/api/v1/places/{$this->place->id}/offers", newOffer())->assertCreated();

    // Another place's offers do not count.
    $other = Place::factory()->for($this->owner)->published()->create();
    $this->postJson("/api/v1/places/{$other->id}/offers", newOffer())->assertCreated();
});

it('reads the limit of active offers from the settings', function (): void {
    PlaceSettings::fake(['active_offers_per_place' => 1]);
    $data = new PlaceOfferData('عرض', Optional::create(), CarbonImmutable::now(), CarbonImmutable::now()->addDay(), Optional::create());

    app(CreatePlaceOffer::class)->handle($this->place, $this->owner, $data);

    expect(fn () => app(CreatePlaceOffer::class)->handle($this->place, $this->owner, $data))->toThrow(TooManyActiveOffers::class);
});

it('edits an offer keeping its end after its start, whichever is sent', function (): void {
    $offer = PlaceOffer::factory()->for($this->place)->create(['title' => 'قديم', 'starts_at' => '2026-12-04 08:00:00', 'ends_at' => '2026-12-10 08:00:00']);
    $path = "/api/v1/places/{$this->place->id}/offers/{$offer->id}";

    $this->patchJson($path, ['title' => 'جديد'])->assertOk()->assertJsonPath('data.title', 'جديد')->assertJsonPath('data.ends_at', '2026-12-10T08:00:00Z');
    $this->patchJson($path, ['ends_at' => '2026-12-04T07:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('ends_at');
    $this->patchJson($path, ['starts_at' => '2026-12-11T08:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('starts_at');
    $this->patchJson($path, ['starts_at' => '2026-12-11T08:00:00Z', 'ends_at' => '2026-12-12T08:00:00Z'])->assertOk()->assertJsonPath('data.starts_at', '2026-12-11T08:00:00Z');
    $this->patchJson($path, ['starts_at' => '2026-12-13T08:00:00Z', 'ends_at' => '2026-12-12T08:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('ends_at');
});

it('shows the owner every offer of their place, and everyone else the running ones', function (): void {
    $running = PlaceOffer::factory()->for($this->place)->create(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
    $later = PlaceOffer::factory()->for($this->place)->create(['starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(3)]);
    $ended = PlaceOffer::factory()->for($this->place)->create(['starts_at' => now()->subDays(5), 'ends_at' => now()->subDays(2)]);

    $this->getJson("/api/v1/places/{$this->place->id}/offers")->assertOk()->assertJsonPath('data.*.id', [$later->id, $running->id, $ended->id]);

    Sanctum::actingAs(User::factory()->create());
    $this->getJson("/api/v1/places/{$this->place->id}/offers")->assertOk()->assertJsonPath('data.*.id', [$running->id]);
});

it('counts only a running offer as "has offers", in the owner\'s own answers too', function (): void {
    PlaceOffer::factory()->for($this->place)->create(['starts_at' => now()->subDays(5), 'ends_at' => now()->subDay()]);
    PlaceOffer::factory()->for($this->place)->create(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);

    $this->patchJson("/api/v1/places/{$this->place->id}", ['delivers' => true])->assertOk()->assertJsonPath('data.has_offers', false);
    $this->getJson('/api/v1/me/places')->assertOk()->assertJsonPath('data.0.has_offers', false);
    $this->putJson("/api/v1/places/{$this->place->id}/hours", ['hours' => []])->assertOk()->assertJsonPath('data.has_offers', false);

    $this->postJson("/api/v1/places/{$this->place->id}/offers", newOffer())->assertCreated();
    $this->postJson("/api/v1/places/{$this->place->id}/pause")->assertOk()->assertJsonPath('data.has_offers', true);
});

it('deletes an offer', function (): void {
    $offer = PlaceOffer::factory()->for($this->place)->create();

    $this->deleteJson("/api/v1/places/{$this->place->id}/offers/{$offer->id}")->assertNoContent();

    expect(PlaceOffer::query()->count())->toBe(0);
});

it('does not change the items or the offers of a closed place', function (): void {
    $item = PlaceItem::factory()->for($this->place)->create();
    $offer = PlaceOffer::factory()->for($this->place)->create();
    $this->place->forceFill(['status' => ContentStatus::Archived])->save();

    $this->postJson("/api/v1/places/{$this->place->id}/items", ['name' => 'جديد'])->assertConflict()->assertJsonPath('code', 'not_editable');
    $this->patchJson("/api/v1/places/{$this->place->id}/items/{$item->id}", ['name' => 'جديد'])->assertConflict();
    $this->putJson("/api/v1/places/{$this->place->id}/items/order", ['items' => [$item->id]])->assertConflict();
    $this->postJson("/api/v1/places/{$this->place->id}/offers", newOffer())->assertConflict()->assertJsonPath('code', 'not_editable');
    $this->patchJson("/api/v1/places/{$this->place->id}/offers/{$offer->id}", ['title' => 'جديد'])->assertConflict();
    $this->deleteJson("/api/v1/places/{$this->place->id}/items/{$item->id}")->assertConflict()->assertJsonPath('code', 'not_editable');
    $this->deleteJson("/api/v1/places/{$this->place->id}/offers/{$offer->id}")->assertConflict()->assertJsonPath('code', 'not_editable');

    expect(PlaceItem::query()->count())->toBe(1)->and(PlaceOffer::query()->count())->toBe(1);
});

it('lets the owner manage items and offers while the place waits for review or is a draft', function (ContentStatus $status): void {
    $this->place->forceFill(['status' => $status])->save();

    $this->postJson("/api/v1/places/{$this->place->id}/items", ['name' => 'صنف'])->assertCreated();
    $this->postJson("/api/v1/places/{$this->place->id}/offers", newOffer())->assertCreated();
    $this->getJson("/api/v1/places/{$this->place->id}/items")->assertOk()->assertJsonCount(1, 'data');
})->with([ContentStatus::Draft, ContentStatus::PendingReview, ContentStatus::Paused, ContentStatus::Rejected]);
