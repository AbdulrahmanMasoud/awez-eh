<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Media\Actions\StoreUpload;
use App\Domains\Media\Models\PendingUpload;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Images;
use Tests\TestCase;

// Invariant 1 for craftsmen: resident B can neither read A's unpublished profile, nor change,
// move, photograph or verify it, nor use A's uploads. Each request carries a real token. The
// owner's routes take no id: they act on the profile of the token's own account.

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->alice = User::factory()->withPhone()->create();
    $this->bob = User::factory()->withPhone()->create();
    $this->aliceToken = $this->alice->createToken('Pixel 8')->plainTextToken;
    $this->bobToken = $this->bob->createToken('iPhone')->plainTextToken;
});

function asAccount(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

it('hides A\'s unpublished profile from B, as if it did not exist', function (ContentStatus $status): void {
    $provider = Provider::factory()->for($this->alice)->inStatus($status)->create();

    asAccount($this->bobToken)->getJson("/api/v1/providers/{$provider->id}")->assertNotFound();
    asAccount($this->bobToken)->postJson("/api/v1/providers/{$provider->id}/contact")->assertNotFound();
    test()->flushHeaders();
    app('auth')->forgetGuards();
    $this->getJson("/api/v1/providers/{$provider->id}")->assertNotFound();

    asAccount($this->aliceToken)->getJson("/api/v1/providers/{$provider->id}")->assertOk()->assertJsonPath('data.location.exact', true);
    asAccount($this->aliceToken)->getJson('/api/v1/me/provider')->assertOk()->assertJsonPath('data.id', $provider->id);
})->with([ContentStatus::Draft, ContentStatus::PendingReview, ContentStatus::Paused, ContentStatus::Rejected, ContentStatus::Archived]);

it('shows B a published profile as a resident sees it: the pin rounded, no status', function (): void {
    $provider = Provider::factory()->for($this->alice)->published()->create();

    asAccount($this->bobToken)->getJson("/api/v1/providers/{$provider->id}")
        ->assertOk()
        ->assertJsonPath('data.location.exact', false)
        ->assertJsonMissingPath('data.status')
        ->assertJsonMissingPath('data.verification');
});

it('gives B nothing to change A\'s profile with: every owner\'s route answers for B\'s own account', function (): void {
    $provider = Provider::factory()->for($this->alice)->published()->create(['display_name' => 'الأسطى علي', 'service_radius_m' => 5_000]);
    $before = $provider->only(['display_name', 'bio', 'service_radius_m', 'status', 'verification', 'updated_at']);

    asAccount($this->bobToken)->getJson('/api/v1/me/provider')->assertNotFound();
    asAccount($this->bobToken)->patchJson('/api/v1/me/provider', ['display_name' => 'اسم بتاع بوب', 'service_radius_km' => 30, 'provider_id' => $provider->id, 'id' => $provider->id])->assertNotFound();

    foreach (['submit', 'pause', 'resume', 'archive'] as $move) {
        asAccount($this->bobToken)->postJson("/api/v1/me/provider/{$move}", ['provider_id' => $provider->id])->assertNotFound();
    }

    asAccount($this->bobToken)->post('/api/v1/me/provider/verification', [
        'id_front' => Images::upload(Images::jpeg()), 'id_back' => Images::upload(Images::jpeg()), 'provider_id' => $provider->id,
    ], ['Accept' => 'application/json'])->assertNotFound();

    // No route addresses a profile by its id to change it.
    asAccount($this->bobToken)->patchJson("/api/v1/providers/{$provider->id}", ['display_name' => 'اسم بتاع بوب'])->assertStatus(405);
    asAccount($this->bobToken)->postJson("/api/v1/providers/{$provider->id}/archive")->assertNotFound();
    asAccount($this->bobToken)->deleteJson("/api/v1/providers/{$provider->id}")->assertStatus(405);

    expect($provider->refresh()->only(['display_name', 'bio', 'service_radius_m', 'status', 'verification', 'updated_at']))->toEqual($before)
        ->and($provider->getMedia(Provider::VERIFICATION_DOCUMENTS))->toHaveCount(0);
});

it('keeps B\'s own profile apart from A\'s: each account moves only its own', function (): void {
    $alices = Provider::factory()->for($this->alice)->published()->create();
    $bobs = Provider::factory()->for($this->bob)->published()->create();

    asAccount($this->bobToken)->postJson('/api/v1/me/provider/pause')->assertOk()->assertJsonPath('data.id', $bobs->id);
    asAccount($this->bobToken)->patchJson('/api/v1/me/provider', ['bio' => 'نبذة بوب.'])->assertOk();

    expect($alices->refresh()->status)->toBe(ContentStatus::Published)
        ->and($alices->bio)->not->toBe('نبذة بوب.')
        ->and($bobs->refresh()->status)->toBe(ContentStatus::Paused);
});

it('refuses A\'s uploads and A\'s photos to B', function (): void {
    $district = District::factory()->for(City::factory())->create();
    $trade = Trade::factory()->create();
    $alicesUpload = app(StoreUpload::class)->handle($this->alice, Images::file(Images::jpeg()))->id;
    $alices = Provider::factory()->for($this->alice)->published()->create();
    $alicesPhoto = app(AddImage::class)->handle($alices, Provider::WORK, Images::file(Images::jpeg()));

    $profile = [
        'display_name' => 'الأسطى بوب', 'trade_ids' => [$trade->id], 'primary_trade_id' => $trade->id,
        'district_id' => $district->id, 'lat' => 30.37, 'lng' => 30.5, 'service_radius_km' => 5,
    ];

    asAccount($this->bobToken)->postJson('/api/v1/me/provider', [...$profile, 'work_photos' => [$alicesUpload]])
        ->assertUnprocessable()->assertJsonPath('code', 'upload_not_available');
    asAccount($this->bobToken)->postJson('/api/v1/me/provider', [...$profile, 'avatar' => $alicesUpload])
        ->assertUnprocessable()->assertJsonPath('code', 'upload_not_available');

    asAccount($this->bobToken)->postJson('/api/v1/me/provider', $profile)->assertCreated();

    asAccount($this->bobToken)->patchJson('/api/v1/me/provider', ['work_photos' => [$alicesPhoto->id]])
        ->assertUnprocessable()->assertJsonPath('code', 'upload_not_available');
    asAccount($this->bobToken)->patchJson('/api/v1/me/provider', ['avatar' => $alicesUpload])
        ->assertUnprocessable()->assertJsonPath('code', 'upload_not_available');

    expect(PendingUpload::query()->whereKey($alicesUpload)->exists())->toBeTrue()
        ->and($alicesPhoto->refresh()->model_id)->toBe($alices->id)
        ->and($this->bob->provider()->sole()->getMedia(Provider::WORK))->toHaveCount(0);
});

it('answers the policy the same way for every status: read published or own, change and delete own only', function (): void {
    $published = Provider::factory()->for($this->alice)->published()->create();
    $draft = Provider::factory()->for(User::factory())->inStatus(ContentStatus::Draft)->create();

    expect(Gate::forUser($this->bob)->inspect('view', $published)->allowed())->toBeTrue()
        ->and(Gate::forUser(null)->inspect('view', $published)->allowed())->toBeTrue()
        ->and(Gate::forUser($this->bob)->inspect('view', $draft)->status())->toBe(404)
        ->and(Gate::forUser($this->bob)->inspect('update', $published)->allowed())->toBeFalse()
        ->and(Gate::forUser($this->bob)->inspect('update', $published)->status())->toBeNull()
        ->and(Gate::forUser($this->bob)->inspect('update', $draft)->status())->toBe(404)
        ->and(Gate::forUser($this->alice)->inspect('update', $published)->allowed())->toBeTrue()
        ->and(Gate::forUser($this->alice)->allows('delete', $published))->toBeTrue()
        ->and(Gate::forUser($this->bob)->allows('delete', $published))->toBeFalse()
        ->and(Gate::forUser($this->bob)->inspect('contact', $draft)->status())->toBe(404)
        // An admin's permissions count only inside the panel: through the API they are a resident.
        ->and(Gate::forUser(User::factory()->admin()->create())->allows('approve', $draft))->toBeFalse()
        ->and(Gate::forUser(User::factory()->admin()->create())->allows('verify', $draft))->toBeFalse()
        ->and(Gate::forUser(User::factory()->admin()->create())->allows('viewPrivateMedia', $draft))->toBeFalse()
        ->and(Gate::forUser(User::factory()->admin()->create())->inspect('view', $draft)->status())->toBe(404);
});

it('never lets a craftsman decide their own verification', function (): void {
    $provider = Provider::factory()->for($this->alice)->published()->verificationPending()->create();

    asAccount($this->aliceToken)->patchJson('/api/v1/me/provider', ['verification' => 'verified', 'verified_at' => now()->toIso8601String()])->assertOk();
    asAccount($this->aliceToken)->postJson('/api/v1/me/provider/verification/approve')->assertNotFound();

    expect($provider->refresh()->verification)->toBe(ProviderVerification::Pending)
        ->and($provider->verified_at)->toBeNull();
});
