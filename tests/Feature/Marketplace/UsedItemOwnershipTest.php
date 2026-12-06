<?php

declare(strict_types=1);

use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Media\Actions\StoreUpload;
use App\Domains\Media\Models\PendingUpload;
use App\Domains\Moderation\Enums\ContentStatus;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Images;
use Tests\TestCase;

// Invariant 1 for used items: resident B can neither read A's unpublished item, nor change, move
// or photograph it, nor use A's uploads or photos. Each request carries a real token.

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->alice = User::factory()->withPhone()->create();
    $this->bob = User::factory()->withPhone()->create();
    $this->aliceToken = $this->alice->createToken('Pixel 8')->plainTextToken;
    $this->bobToken = $this->bob->createToken('iPhone')->plainTextToken;
});

function asSeller(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

it('hides A\'s unpublished item from B, as if it did not exist', function (ContentStatus $status): void {
    $item = UsedItem::factory()->for($this->alice)->inStatus($status)->create();
    $before = $item->only(['title', 'status', 'price']);

    asSeller($this->bobToken)->getJson("/api/v1/used-items/{$item->id}")->assertNotFound();
    asSeller($this->bobToken)->patchJson("/api/v1/used-items/{$item->id}", ['title' => 'عنوان بتاع بوب'])->assertNotFound();
    asSeller($this->bobToken)->patchJson("/api/v1/used-items/{$item->id}", ['photos' => []])->assertNotFound();

    foreach (['submit', 'pause', 'resume', 'sold', 'archive', 'contact'] as $move) {
        asSeller($this->bobToken)->postJson("/api/v1/used-items/{$item->id}/{$move}")->assertNotFound();
    }

    asSeller($this->bobToken)->getJson('/api/v1/me/used-items')->assertJsonCount(0, 'data');
    asSeller($this->aliceToken)->getJson("/api/v1/used-items/{$item->id}")->assertOk();
    asSeller($this->aliceToken)->getJson('/api/v1/me/used-items')->assertJsonCount(1, 'data');

    expect($item->refresh()->only(['title', 'status', 'price']))->toEqual($before);
})->with([ContentStatus::Draft, ContentStatus::PendingReview, ContentStatus::Rejected, ContentStatus::Paused, ContentStatus::Sold, ContentStatus::Archived]);

it('lets B see A\'s published item but not change or move it', function (string $method, string $path, array $body): void {
    $item = UsedItem::factory()->for($this->alice)->published()->create();
    $before = $item->only(['title', 'status', 'price', 'negotiable']);

    asSeller($this->bobToken)->json($method, str_replace('{id}', $item->id, $path), $body)
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    asSeller($this->bobToken)->getJson("/api/v1/used-items/{$item->id}")->assertOk();

    expect($item->refresh()->only(['title', 'status', 'price', 'negotiable']))->toEqual($before);
})->with([
    'edit' => ['PATCH', '/api/v1/used-items/{id}', ['title' => 'عنوان بتاع بوب']],
    'the price' => ['PATCH', '/api/v1/used-items/{id}', ['price' => '1']],
    'photos' => ['PATCH', '/api/v1/used-items/{id}', ['photos' => []]],
    'submit' => ['POST', '/api/v1/used-items/{id}/submit', []],
    'pause' => ['POST', '/api/v1/used-items/{id}/pause', []],
    'resume' => ['POST', '/api/v1/used-items/{id}/resume', []],
    'sold' => ['POST', '/api/v1/used-items/{id}/sold', []],
    'archive' => ['POST', '/api/v1/used-items/{id}/archive', []],
]);

it('lists each seller their own items only', function (): void {
    $alices = UsedItem::factory()->for($this->alice)->inStatus(ContentStatus::Draft)->create();
    $bobs = UsedItem::factory()->for($this->bob)->published()->create();

    expect(asSeller($this->aliceToken)->getJson('/api/v1/me/used-items')->json('data.*.id'))->toBe([$alices->id])
        ->and(asSeller($this->bobToken)->getJson('/api/v1/me/used-items')->json('data.*.id'))->toBe([$bobs->id]);
});

it('refuses A\'s uploads to B, when listing and when editing', function (): void {
    $alicesUpload = app(StoreUpload::class)->handle($this->alice, Images::file(Images::jpeg()))->id;
    $bobs = UsedItem::factory()->for($this->bob)->inStatus(ContentStatus::Draft)->create();

    asSeller($this->bobToken)->patchJson("/api/v1/used-items/{$bobs->id}", ['photos' => [$alicesUpload]])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'upload_not_available');

    asSeller($this->bobToken)->postJson('/api/v1/used-items', [
        'category' => 'books', 'title' => 'كتب تالتة ثانوي', 'description' => 'الكتب كلها بحالة كويسة.', 'price' => '200',
        'condition' => 'good', 'district_id' => $bobs->district_id, 'photos' => [$alicesUpload],
    ])->assertUnprocessable()->assertJsonPath('code', 'upload_not_available');

    expect(PendingUpload::query()->whereKey($alicesUpload)->exists())->toBeTrue()
        ->and($bobs->refresh()->getMedia('photos'))->toHaveCount(0)
        ->and(UsedItem::query()->whereBelongsTo($this->bob)->count())->toBe(1);
});

it('refuses A\'s item photos as B\'s, so they cannot be moved between items', function (): void {
    $alices = UsedItem::factory()->for($this->alice)->inStatus(ContentStatus::Draft)->create();
    $upload = app(StoreUpload::class)->handle($this->alice, Images::file(Images::jpeg()))->id;
    asSeller($this->aliceToken)->patchJson("/api/v1/used-items/{$alices->id}", ['photos' => [$upload]])->assertOk();
    $photo = $alices->refresh()->getFirstMedia('photos')?->id;
    $bobs = UsedItem::factory()->for($this->bob)->inStatus(ContentStatus::Draft)->create();

    asSeller($this->bobToken)->patchJson("/api/v1/used-items/{$bobs->id}", ['photos' => [$photo]])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'upload_not_available');

    expect($alices->refresh()->getFirstMedia('photos')?->id)->toBe($photo);
});

it('asks a guest to sign in for everything but reading', function (string $method, string $path): void {
    $item = UsedItem::factory()->for($this->alice)->published()->create();

    $this->json($method, str_replace('{id}', $item->id, $path))
        ->assertUnauthorized()
        ->assertJsonPath('code', 'unauthenticated');
})->with([
    'sell' => ['POST', '/api/v1/used-items'],
    'edit' => ['PATCH', '/api/v1/used-items/{id}'],
    'submit' => ['POST', '/api/v1/used-items/{id}/submit'],
    'pause' => ['POST', '/api/v1/used-items/{id}/pause'],
    'resume' => ['POST', '/api/v1/used-items/{id}/resume'],
    'sold' => ['POST', '/api/v1/used-items/{id}/sold'],
    'archive' => ['POST', '/api/v1/used-items/{id}/archive'],
    'contact' => ['POST', '/api/v1/used-items/{id}/contact'],
    'own list' => ['GET', '/api/v1/me/used-items'],
]);

it('gives an admin nothing more than a resident through the API', function (): void {
    $moderator = User::factory()->admin(AdminRole::Moderator)->create();
    $item = UsedItem::factory()->for($this->alice)->create();

    asSeller($moderator->createToken('Laptop')->plainTextToken)->getJson("/api/v1/used-items/{$item->id}")->assertNotFound();

    expect(Gate::forUser($moderator)->allows('approve', $item))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('reject', $item))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('revealOwnerPhone', $item))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('viewAny', UsedItem::class))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('create', UsedItem::class))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('delete', $item))->toBeTrue()
        ->and(Gate::forUser($this->bob)->allows('delete', $item))->toBeFalse();
});
