<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserBlock;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Requests\Actions\MatchRequest;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use App\Support\Geo\Point;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->me = User::factory()->withPhone()->create();
    $this->other = User::factory()->withPhone()->create(['name' => 'محمود عبد الله']);
});

it('blocks an account once, lists it, and lifts the block', function (): void {
    Sanctum::actingAs($this->me);

    $this->postJson("/api/v1/blocks/{$this->other->id}")->assertOk()
        ->assertJsonPath('data.user_id', $this->other->id)
        ->assertJsonPath('data.name', 'محمود عبد الله');
    $this->postJson("/api/v1/blocks/{$this->other->id}")->assertOk();

    expect(UserBlock::query()->count())->toBe(1);

    $this->getJson('/api/v1/me/blocks')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', $this->other->id);

    $this->deleteJson("/api/v1/blocks/{$this->other->id}")->assertNoContent();
    $this->deleteJson("/api/v1/blocks/{$this->other->id}")->assertNoContent();
    $this->getJson('/api/v1/me/blocks')->assertOk()->assertJsonCount(0, 'data');
});

it('shows a resident their own blocks only', function (): void {
    UserBlock::factory()->between($this->other, $this->me)->create();

    Sanctum::actingAs($this->me);
    $this->getJson('/api/v1/me/blocks')->assertOk()->assertJsonCount(0, 'data');

    // Lifting someone else's block of me does nothing.
    $this->deleteJson("/api/v1/blocks/{$this->other->id}")->assertNoContent();
    expect(UserBlock::query()->count())->toBe(1);
});

it('refuses to block oneself, an admin, the platform or an account that is gone', function (): void {
    Sanctum::actingAs($this->me);
    $platform = User::factory()->create(['email' => config('awez.platform_account.email')]);

    foreach ([$this->me, User::factory()->admin()->create(), $platform, User::factory()->suspended()->create()] as $account) {
        $this->postJson("/api/v1/blocks/{$account->id}")->assertUnprocessable()->assertJsonPath('code', 'cannot_block');
    }

    $this->postJson('/api/v1/blocks/019ac6a0-11aa-7b22-8c33-4d55e66f7a01')->assertNotFound();
    expect(UserBlock::query()->count())->toBe(0);
});

it('hides the blocked account\'s listings from the blocker\'s lists and search, and from nobody else', function (): void {
    $property = Property::factory()->for($this->other)->published()->create(['title' => 'شقة الاختبار']);
    Provider::factory()->for($this->other)->published()->create(['display_name' => 'أسطى الاختبار']);
    Place::factory()->for($this->other)->published()->create(['name' => 'مطعم الاختبار']);
    UsedItem::factory()->for($this->other)->published()->create(['title' => 'كرسي الاختبار']);
    // A place nobody owns is never hidden by a block.
    Place::factory()->published()->create(['user_id' => null, 'name' => 'صيدلية الاختبار']);
    UserBlock::factory()->between($this->me, $this->other)->create();

    $lists = ['properties' => 0, 'providers' => 0, 'places' => 1, 'used-items' => 0];

    Sanctum::actingAs($this->me);
    foreach ($lists as $list => $left) {
        $this->getJson("/api/v1/{$list}")->assertOk()->assertJsonCount($left, 'data');
        $this->getJson("/api/v1/{$list}?q=الاختبار")->assertOk()->assertJsonCount($left, 'data');
    }
    $search = $this->getJson('/api/v1/search?q=الاختبار')->assertOk();
    expect($search->json('data.properties.items'))->toBe([])
        ->and($search->json('data.providers.items'))->toBe([])
        ->and($search->json('data.used_items.items'))->toBe([])
        ->and($search->json('data.places.items'))->toHaveCount(1);

    // The blocked account, and everyone else, still see them all.
    foreach ([$this->other, User::factory()->create()] as $reader) {
        Sanctum::actingAs($reader);
        foreach (array_keys($lists) as $list) {
            expect($this->getJson("/api/v1/{$list}")->assertOk()->json('data'))->not->toBe([]);
        }
    }

    expect($this->getJson("/api/v1/properties/{$property->id}")->assertOk()->json('data.advertiser.id'))->toBe($this->other->id);
});

it('never shows an account id on a brokered property', function (): void {
    $property = Property::factory()->for($this->other)->published()->create(['brokered' => true]);

    $body = $this->getJson("/api/v1/properties/{$property->id}")->assertOk();

    expect($body->json('data.advertiser'))->not->toHaveKey('id')
        ->and($body->getContent())->not->toContain($this->other->id);
});

it('hides each side\'s public requests from the other, and takes no reply across a block', function (): void {
    $mine = ServiceRequest::factory()->for($this->me)->create(['area' => RequestArea::Other, 'expires_at' => now()->addDays(7)]);
    $theirs = ServiceRequest::factory()->for($this->other)->create(['area' => RequestArea::Marketplace, 'expires_at' => now()->addDays(7)]);
    UserBlock::factory()->between($this->me, $this->other)->create();

    // The blocker no longer sees the blocked account's request.
    Sanctum::actingAs($this->me);
    expect($this->getJson('/api/v1/requests/open')->assertOk()->json('data.*.id'))->toBe([$mine->id]);
    $this->getJson("/api/v1/requests/{$theirs->id}")->assertNotFound();

    // The blocked account cannot read or answer the blocker's request: to them it is not there.
    Sanctum::actingAs($this->other);
    expect($this->getJson('/api/v1/requests/open')->assertOk()->json('data.*.id'))->toBe([$theirs->id]);
    $this->getJson("/api/v1/requests/{$mine->id}")->assertNotFound();
    $this->postJson("/api/v1/requests/{$mine->id}/replies", ['body' => 'أقدر أساعدك في ده.'])->assertNotFound();

    // Someone else sees both.
    Sanctum::actingAs(User::factory()->withPhone()->create());
    $this->getJson('/api/v1/requests/open')->assertOk()->assertJsonCount(2, 'data');
});

it('hides a reply the blocked account wrote before the block from the request\'s owner', function (): void {
    $request = ServiceRequest::factory()->for($this->me)->create(['area' => RequestArea::Other, 'expires_at' => now()->addDays(7)]);
    RequestReply::factory()->for($request, 'request')->for($this->other)->create();
    $kept = RequestReply::factory()->for($request, 'request')->for(User::factory()->withPhone())->create();

    Sanctum::actingAs($this->me);
    expect($this->getJson("/api/v1/requests/{$request->id}")->assertOk()->json('data.replies.*.replier.id'))->toHaveCount(2);

    UserBlock::factory()->between($this->me, $this->other)->create();

    expect($this->getJson("/api/v1/requests/{$request->id}")->assertOk()->json('data.replies.*.id'))->toBe([$kept->id]);
});

it('does not give a number across a block, either way, and says nothing of the block', function (): void {
    $theirs = UsedItem::factory()->for($this->other)->published()->create();
    $mine = Provider::factory()->for($this->me)->published()->create();
    $property = Property::factory()->for($this->other)->published()->create();
    UserBlock::factory()->between($this->me, $this->other)->create();

    Sanctum::actingAs($this->other);
    $this->postJson("/api/v1/providers/{$mine->id}/contact")->assertStatus(409)->assertJsonPath('code', 'contact_unavailable');

    Sanctum::actingAs($this->me);
    $this->postJson("/api/v1/used-items/{$theirs->id}/contact")->assertStatus(409)->assertJsonPath('code', 'contact_unavailable');
    $this->postJson("/api/v1/properties/{$property->id}/contact")->assertStatus(409)->assertJsonPath('code', 'contact_unavailable');

    Sanctum::actingAs(User::factory()->withPhone()->create());
    $this->postJson("/api/v1/used-items/{$theirs->id}/contact")->assertOk();
});

it('never matches a request to an account with a block between them, whoever blocked', function (): void {
    $trade = Trade::factory()->create();
    $pin = new Point(30.3705, 30.5085);
    $blockedByMe = Provider::factory()->published()->withTrade($trade)->create(['location' => $pin, 'service_radius_m' => 5000]);
    $blockedMe = Provider::factory()->published()->withTrade($trade)->create(['location' => $pin, 'service_radius_m' => 5000]);
    $neutral = Provider::factory()->published()->withTrade($trade)->create(['location' => $pin, 'service_radius_m' => 5000]);
    UserBlock::factory()->between($this->me, $blockedByMe->user)->create();
    UserBlock::factory()->between($blockedMe->user, $this->me)->create();
    $request = ServiceRequest::factory()->for($this->me)->create(['area' => RequestArea::Services, 'trade_id' => $trade->id, 'location' => $pin, 'expires_at' => now()->addDays(7)]);

    app(MatchRequest::class)->handle($request->id);

    expect(RequestMatch::query()->pluck('user_id')->all())->toBe([$neutral->user_id]);
});

it('removes an account\'s blocks, both ways, when it is deleted', function (): void {
    UserBlock::factory()->between($this->me, $this->other)->create();
    UserBlock::factory()->between($this->other, $this->me)->create();
    UserBlock::factory()->between($this->other, User::factory()->create())->create();

    Sanctum::actingAs($this->me);
    $this->deleteJson('/api/v1/me')->assertSuccessful();

    expect(UserBlock::query()->count())->toBe(1);
});
