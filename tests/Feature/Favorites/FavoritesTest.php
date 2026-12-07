<?php

declare(strict_types=1);

use App\Domains\Favorites\Models\Favorite;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->me = User::factory()->create();
    $this->property = Property::factory()->published()->create(['title' => 'شقة للإيجار في الحي السابع']);
});

it('saves an item once, and removes it', function (): void {
    Sanctum::actingAs($this->me);

    $this->putJson("/api/v1/favorites/property/{$this->property->id}")->assertNoContent();
    $this->putJson("/api/v1/favorites/property/{$this->property->id}")->assertNoContent();
    expect(Favorite::query()->where('user_id', $this->me->id)->count())->toBe(1);

    $this->deleteJson("/api/v1/favorites/property/{$this->property->id}")->assertNoContent();
    $this->deleteJson("/api/v1/favorites/property/{$this->property->id}")->assertNoContent();
    expect(Favorite::query()->count())->toBe(0);
});

it('saves every kind, and nothing else', function (): void {
    Sanctum::actingAs($this->me);

    $this->putJson('/api/v1/favorites/provider/'.Provider::factory()->published()->create()->id)->assertNoContent();
    $this->putJson('/api/v1/favorites/place/'.Place::factory()->published()->create()->id)->assertNoContent();
    $this->putJson('/api/v1/favorites/used_item/'.UsedItem::factory()->published()->create()->id)->assertNoContent();
    $this->putJson("/api/v1/favorites/request/{$this->property->id}")->assertUnprocessable()->assertJsonValidationErrors('type');
    $this->putJson('/api/v1/favorites/property/abc')->assertUnprocessable()->assertJsonValidationErrors('id');

    expect(Favorite::query()->count())->toBe(3);
});

it('does not save what is not public, or missing', function (): void {
    Sanctum::actingAs($this->me);

    $this->putJson('/api/v1/favorites/property/'.Property::factory()->create()->id)->assertNotFound();
    $this->putJson('/api/v1/favorites/property/019ac6a0-11aa-7b22-8c33-4d55e66f7a01')->assertNotFound();
    // The id of a craftsman is not a property.
    $this->putJson('/api/v1/favorites/property/'.Provider::factory()->published()->create()->id)->assertNotFound();
});

it('needs a sign-in', function (): void {
    $this->putJson("/api/v1/favorites/property/{$this->property->id}")->assertUnauthorized();
    $this->getJson('/api/v1/me/favorites')->assertUnauthorized();
});

it('limits how many items an account saves', function (): void {
    config(['awez.favorites.per_account' => 1]);
    Sanctum::actingAs($this->me);

    $this->putJson("/api/v1/favorites/property/{$this->property->id}")->assertNoContent();
    $this->putJson('/api/v1/favorites/property/'.Property::factory()->published()->create()->id)
        ->assertUnprocessable()->assertJsonPath('code', 'too_many_favorites')->assertJsonPath('errors.limit', 1);
    // Saving the same one again is still nothing.
    $this->putJson("/api/v1/favorites/property/{$this->property->id}")->assertNoContent();
});

it('lists my saved items, latest first, with one that is no longer public marked unavailable', function (): void {
    $item = UsedItem::factory()->published()->create(['title' => 'غسالة توشيبا 10 كيلو']);
    $place = Place::factory()->published()->create(['name' => 'مطعم البيت']);
    Sanctum::actingAs($this->me);
    foreach ([['property', $this->property->id], ['used_item', $item->id], ['place', $place->id]] as [$type, $id]) {
        $this->putJson("/api/v1/favorites/{$type}/{$id}")->assertNoContent();
        $this->travel(1)->seconds();
    }
    // Someone else's favorite is not mine.
    Favorite::factory()->create();

    $item->forceFill(['status' => 'sold'])->save();

    $rows = $this->getJson('/api/v1/me/favorites')->assertOk()->assertJsonCount(3, 'data')->json('data');

    expect(array_column($rows, 'type'))->toBe(['place', 'used_item', 'property'])
        ->and($rows[1])->toMatchArray(['id' => $item->id, 'title' => 'غسالة توشيبا 10 كيلو', 'available' => false, 'item' => null])
        ->and($rows[0]['available'])->toBeTrue()
        ->and($rows[0]['item']['name'])->toBe('مطعم البيت')
        ->and($rows[2]['item']['id'])->toBe($this->property->id)
        ->and($rows[2]['item']['is_favorite'])->toBeTrue();

    $this->getJson('/api/v1/me/favorites?type=property')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->property->id);
    $this->getJson('/api/v1/me/favorites?type=request')->assertUnprocessable()->assertJsonValidationErrors('type');

    // An unavailable one can still be removed.
    $this->deleteJson("/api/v1/favorites/used_item/{$item->id}")->assertNoContent();
    $this->getJson('/api/v1/me/favorites')->assertOk()->assertJsonCount(2, 'data');
});

it('marks saved items on lists and pages for the caller, false for a guest and for others', function (): void {
    $other = Property::factory()->published()->create();
    Favorite::factory()->for($this->me)->create(['favoritable_type' => 'property', 'favoritable_id' => $this->property->id]);

    $marks = fn (): array => collect($this->getJson('/api/v1/properties')->assertOk()->json('data'))->pluck('is_favorite', 'id')->all();

    expect($marks())->toBe([$other->id => false, $this->property->id => false]);

    Sanctum::actingAs($this->me);
    expect($marks())->toBe([$other->id => false, $this->property->id => true]);
    $this->getJson("/api/v1/properties/{$this->property->id}")->assertOk()->assertJsonPath('data.is_favorite', true);
    expect(collect($this->getJson('/api/v1/search?q='.urlencode('شقة للإيجار في الحي السابع'))->assertOk()->json('data.properties.items'))->pluck('is_favorite', 'id')->get($this->property->id))->toBeTrue();

    Sanctum::actingAs(User::factory()->create());
    expect($marks())->toBe([$other->id => false, $this->property->id => false]);
});

it('marks a whole page with one query, whatever its length', function (): void {
    Property::factory()->count(12)->published()->create()->each(fn (Property $property) => Favorite::factory()->for($this->me)->create(['favoritable_type' => 'property', 'favoritable_id' => $property->id]));
    Sanctum::actingAs($this->me);

    DB::enableQueryLog();
    $this->getJson('/api/v1/properties')->assertOk()->assertJsonCount(13, 'data');
    $favorites = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], '"favorites"'));
    DB::disableQueryLog();

    expect($favorites)->toHaveCount(1);
});

it('removes an account\'s favorites when it is deleted', function (): void {
    Sanctum::actingAs($this->me);
    $this->putJson("/api/v1/favorites/property/{$this->property->id}")->assertNoContent();
    $this->deleteJson('/api/v1/me')->assertSuccessful();

    expect(Favorite::query()->count())->toBe(0);
});
