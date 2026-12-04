<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Media\Actions\StoreUpload;
use App\Domains\Media\Models\PendingUpload;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Models\OpeningHour;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceClaim;
use App\Domains\Places\Models\PlaceItem;
use App\Domains\Places\Models\PlaceOffer;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Images;
use Tests\TestCase;

// Invariant 1 for places: resident B can neither read A's unpublished place, nor change it, its
// hours, its items or its offers, nor move it, nor use A's uploads, nor read A's claims. Each
// request carries a real token.

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->alice = User::factory()->withPhone()->create();
    $this->bob = User::factory()->withPhone()->create();
    $this->aliceToken = $this->alice->createToken('Pixel 8')->plainTextToken;
    $this->bobToken = $this->bob->createToken('iPhone')->plainTextToken;
});

function asPlaceAccount(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

/**
 * Every owner route of a place, with a body that would pass validation.
 *
 * @return list<array{string, string, array<string, mixed>}>
 */
function ownerRoutesOf(Place $place, PlaceItem $item, PlaceOffer $offer): array
{
    $base = "/api/v1/places/{$place->id}";

    return [
        ['PATCH', $base, ['name' => 'اسم من حد تاني']],
        ['POST', "{$base}/submit", []],
        ['POST', "{$base}/pause", []],
        ['POST', "{$base}/resume", []],
        ['POST', "{$base}/archive", []],
        ['PUT', "{$base}/hours", ['hours' => []]],
        ['POST', "{$base}/items", ['name' => 'صنف من حد تاني']],
        ['PUT', "{$base}/items/order", ['items' => [$item->id]]],
        ['PATCH', "{$base}/items/{$item->id}", ['name' => 'صنف من حد تاني']],
        ['DELETE', "{$base}/items/{$item->id}", []],
        ['POST', "{$base}/offers", ['title' => 'عرض من حد تاني', 'starts_at' => now()->toIso8601String(), 'ends_at' => now()->addDay()->toIso8601String()]],
        ['PATCH', "{$base}/offers/{$offer->id}", ['title' => 'عرض من حد تاني']],
        ['DELETE', "{$base}/offers/{$offer->id}", []],
    ];
}

function placeWithContent(User $owner, ContentStatus $status): array
{
    $place = Place::factory()->for($owner)->inStatus($status)->create(['name' => 'مكان أليس']);
    OpeningHour::factory()->for($place)->create(['weekday' => 1]);
    $item = PlaceItem::factory()->for($place)->create(['name' => 'صنف أليس']);
    $offer = PlaceOffer::factory()->for($place)->create(['title' => 'عرض أليس']);

    return [$place, $item, $offer];
}

it('hides A\'s unpublished place from B, as if it did not exist', function (ContentStatus $status): void {
    [$place] = placeWithContent($this->alice, $status);

    foreach (['', '/items', '/offers'] as $suffix) {
        asPlaceAccount($this->bobToken)->getJson("/api/v1/places/{$place->id}{$suffix}")->assertNotFound();
    }

    test()->flushHeaders();
    app('auth')->forgetGuards();
    $this->getJson("/api/v1/places/{$place->id}")->assertNotFound();

    asPlaceAccount($this->aliceToken)->getJson("/api/v1/places/{$place->id}")->assertOk()->assertJsonPath('data.name', 'مكان أليس');
    asPlaceAccount($this->aliceToken)->getJson("/api/v1/places/{$place->id}/items")->assertOk()->assertJsonCount(1, 'data');
    asPlaceAccount($this->aliceToken)->getJson('/api/v1/me/places')->assertOk()->assertJsonPath('data.0.id', $place->id);
    asPlaceAccount($this->bobToken)->getJson('/api/v1/me/places')->assertOk()->assertJsonCount(0, 'data');
})->with([ContentStatus::Draft, ContentStatus::PendingReview, ContentStatus::Paused, ContentStatus::Rejected, ContentStatus::Archived]);

it('shows B a published place as any resident sees it: no status, no owner', function (): void {
    [$place] = placeWithContent($this->alice, ContentStatus::Published);

    asPlaceAccount($this->bobToken)->getJson("/api/v1/places/{$place->id}")
        ->assertOk()
        ->assertJsonMissingPath('data.status')
        ->assertJsonMissingPath('data.allowed_actions')
        ->assertJsonPath('data.claimable', false);
});

it('refuses every change B tries on A\'s place, its hours, items and offers', function (ContentStatus $status, int $answer): void {
    [$place, $item, $offer] = placeWithContent($this->alice, $status);

    foreach (ownerRoutesOf($place, $item, $offer) as [$method, $path, $body]) {
        asPlaceAccount($this->bobToken)->json($method, $path, $body)->assertStatus($answer);
    }

    expect($place->refresh()->name)->toBe('مكان أليس')
        ->and($place->status)->toBe($status)
        ->and($place->user_id)->toBe($this->alice->id)
        ->and($place->openingHours()->count())->toBe(1)
        ->and($place->items()->pluck('name')->all())->toBe(['صنف أليس'])
        ->and($place->offers()->pluck('title')->all())->toBe(['عرض أليس']);
})->with([
    // A published place exists for everyone: changing it is forbidden. An unpublished one is missing.
    'published' => [ContentStatus::Published, 403],
    'a draft' => [ContentStatus::Draft, 404],
    'waiting for review' => [ContentStatus::PendingReview, 404],
    'paused' => [ContentStatus::Paused, 404],
    'rejected' => [ContentStatus::Rejected, 404],
    'archived' => [ContentStatus::Archived, 404],
]);

it('refuses every change on a place nobody owns', function (): void {
    $place = Place::factory()->unclaimed()->published()->create(['name' => 'مكان بلا مالك']);
    $item = PlaceItem::factory()->for($place)->create();
    $offer = PlaceOffer::factory()->for($place)->create();

    foreach (ownerRoutesOf($place, $item, $offer) as [$method, $path, $body]) {
        asPlaceAccount($this->bobToken)->json($method, $path, $body)->assertForbidden();
    }

    expect($place->refresh()->name)->toBe('مكان بلا مالك')->and($place->items()->count())->toBe(1);
});

it('lets A do each of those on their own place', function (): void {
    [$place, $item, $offer] = placeWithContent($this->alice, ContentStatus::Published);

    asPlaceAccount($this->aliceToken)->patchJson("/api/v1/places/{$place->id}", ['delivers' => true])->assertOk();
    asPlaceAccount($this->aliceToken)->putJson("/api/v1/places/{$place->id}/hours", ['hours' => []])->assertOk();
    asPlaceAccount($this->aliceToken)->patchJson("/api/v1/places/{$place->id}/items/{$item->id}", ['name' => 'صنف جديد'])->assertOk();
    asPlaceAccount($this->aliceToken)->patchJson("/api/v1/places/{$place->id}/offers/{$offer->id}", ['title' => 'عرض جديد'])->assertOk();
    asPlaceAccount($this->aliceToken)->deleteJson("/api/v1/places/{$place->id}/offers/{$offer->id}")->assertNoContent();
    asPlaceAccount($this->aliceToken)->postJson("/api/v1/places/{$place->id}/pause")->assertOk();
});

it('does not let B reach A\'s item through B\'s own place', function (): void {
    [, $item, $offer] = placeWithContent($this->alice, ContentStatus::Published);
    $bobs = Place::factory()->for($this->bob)->published()->create();

    asPlaceAccount($this->bobToken)->patchJson("/api/v1/places/{$bobs->id}/items/{$item->id}", ['name' => 'مسروق'])->assertNotFound();
    asPlaceAccount($this->bobToken)->deleteJson("/api/v1/places/{$bobs->id}/items/{$item->id}")->assertNotFound();
    asPlaceAccount($this->bobToken)->patchJson("/api/v1/places/{$bobs->id}/offers/{$offer->id}", ['title' => 'مسروق'])->assertNotFound();
    asPlaceAccount($this->bobToken)->deleteJson("/api/v1/places/{$bobs->id}/offers/{$offer->id}")->assertNotFound();
    asPlaceAccount($this->bobToken)->putJson("/api/v1/places/{$bobs->id}/items/order", ['items' => [$item->id]])->assertOk()->assertJsonCount(0, 'data');

    expect($item->refresh()->name)->toBe('صنف أليس')->and($item->place_id)->not->toBe($bobs->id)->and($offer->refresh()->title)->toBe('عرض أليس');
});

it('refuses A\'s uploads and A\'s photos to B', function (): void {
    $upload = app(StoreUpload::class)->handle($this->alice, Images::file(Images::jpeg()));
    $bobs = Place::factory()->for($this->bob)->published()->create();
    $item = PlaceItem::factory()->for($bobs)->create();
    [$alices] = placeWithContent($this->alice, ContentStatus::Published);
    $photo = app(AddImage::class)->handle($alices, Place::PHOTOS, Images::file(Images::jpeg()));

    asPlaceAccount($this->bobToken)->patchJson("/api/v1/places/{$bobs->id}", ['logo' => $upload->id])->assertUnprocessable()->assertJsonPath('code', 'upload_not_available');
    asPlaceAccount($this->bobToken)->patchJson("/api/v1/places/{$bobs->id}", ['photos' => [$photo->id]])->assertUnprocessable()->assertJsonPath('code', 'upload_not_available');
    asPlaceAccount($this->bobToken)->patchJson("/api/v1/places/{$bobs->id}/items/{$item->id}", ['photo' => $upload->id])->assertUnprocessable()->assertJsonPath('code', 'upload_not_available');
    asPlaceAccount($this->bobToken)->postJson("/api/v1/places/{$bobs->id}/offers", ['title' => 'عرض', 'starts_at' => now()->toIso8601String(), 'ends_at' => now()->addDay()->toIso8601String(), 'photo' => $upload->id])
        ->assertUnprocessable()->assertJsonPath('code', 'upload_not_available');

    expect(PendingUpload::query()->whereKey($upload->id)->exists())->toBeTrue()
        ->and($alices->refresh()->getMedia(Place::PHOTOS))->toHaveCount(1)
        ->and($bobs->offers()->count())->toBe(0);
});

it('shows a resident only their own claims', function (): void {
    $alices = PlaceClaim::factory()->for($this->alice)->create(['note' => 'ملاحظة أليس الخاصة']);
    $bobs = PlaceClaim::factory()->for($this->bob)->create();

    $response = asPlaceAccount($this->bobToken)->getJson('/api/v1/me/place-claims')->assertOk()->assertJsonPath('data.*.id', [$bobs->id]);

    expect((string) $response->getContent())->not->toContain('ملاحظة أليس الخاصة')->not->toContain($alices->id);
});

it('answers through the policies as the API does', function (): void {
    [$draft] = placeWithContent($this->alice, ContentStatus::Draft);
    [$published] = placeWithContent($this->alice, ContentStatus::Published);
    $claim = PlaceClaim::factory()->for($this->alice)->create();

    expect(Gate::forUser($this->alice)->allows('view', $draft))->toBeTrue()
        ->and(Gate::forUser($this->bob)->allows('view', $draft))->toBeFalse()
        ->and(Gate::forUser(null)->allows('view', $draft))->toBeFalse()
        ->and(Gate::forUser(null)->allows('view', $published))->toBeTrue()
        ->and(Gate::forUser($this->alice)->allows('update', $published))->toBeTrue()
        ->and(Gate::forUser($this->bob)->allows('update', $published))->toBeFalse()
        ->and(Gate::forUser($this->bob)->allows('delete', $published))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('delete', $published))->toBeTrue()
        ->and(Gate::forUser($this->bob)->allows('claim', $published))->toBeTrue()
        ->and(Gate::forUser($this->bob)->allows('claim', $draft))->toBeFalse()
        // Admin abilities count only in the panel: through the API nobody approves, creates or decides.
        ->and(Gate::forUser($this->alice)->allows('approve', $draft))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('reject', $published))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('create', Place::class))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('viewAny', Place::class))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('view', $claim))->toBeTrue()
        ->and(Gate::forUser($this->bob)->allows('view', $claim))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('decide', $claim))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('viewPrivateMedia', $claim))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('update', $claim))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('delete', $claim))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('update', PlaceItem::factory()->for($published)->create()))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('update', PlaceOffer::factory()->for($published)->create()))->toBeFalse();
});
