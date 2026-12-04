<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\StoreUpload;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Models\PendingUpload;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Support\ContentLog;
use App\Domains\Services\Enums\PriceUnit;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\ProviderPrice;
use App\Domains\Services\Models\Trade;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Images;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->district = District::factory()->for(City::factory())->create();
    $this->plumber = Trade::factory()->create(['name_ar' => 'سباك', 'slug' => 'plumber', 'sort_order' => 1]);
    $this->electrician = Trade::factory()->create(['name_ar' => 'كهربائي', 'slug' => 'electrician', 'sort_order' => 2]);
    $this->owner = User::factory()->withPhone()->create();
    Sanctum::actingAs($this->owner);
});

/**
 * @return list<string> ids of new pending uploads
 */
function craftsmanUploads(User $user, int $count): array
{
    return array_map(fn (): string => app(StoreUpload::class)->handle($user, Images::file(Images::jpeg()))->id, range(1, $count));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function newProfile(array $overrides = []): array
{
    return [
        'display_name' => 'الأسطى محمود السباك',
        'bio' => 'تركيب وصيانة الأدوات الصحية وكشف التسريبات.',
        'trade_ids' => [test()->plumber->id, test()->electrician->id],
        'primary_trade_id' => test()->plumber->id,
        'prices' => [
            ['label' => 'المعاينة', 'price_from' => '100', 'price_to' => null, 'unit' => 'visit'],
            ['label' => 'تغيير خلاط', 'price_from' => '150.50', 'price_to' => '250.75', 'unit' => 'job'],
        ],
        'district_id' => test()->district->id,
        'lat' => 30.370512,
        'lng' => 30.508531,
        'service_radius_km' => 10,
        'years_experience' => 12,
        ...$overrides,
    ];
}

/**
 * The signed-in craftsman's profile, made through the API and put in a status.
 *
 * @param  array<string, mixed>  $overrides
 */
function ownProfile(ContentStatus $status = ContentStatus::Published, array $overrides = []): Provider
{
    $id = test()->postJson('/api/v1/me/provider', newProfile($overrides))->assertCreated()->json('data.id');
    $provider = Provider::query()->findOrFail($id);
    $provider->forceFill(['status' => $status, 'published_at' => $status === ContentStatus::Draft ? null : now()])->save();

    return $provider->refresh();
}

it('creates a craftsman\'s profile as a draft, with its trades, prices to the piaster, and the exact pin', function (): void {
    $response = $this->postJson('/api/v1/me/provider', newProfile())->assertCreated();

    $provider = Provider::query()->sole();

    expect($provider->user_id)->toBe($this->owner->id)
        ->and($provider->status)->toBe(ContentStatus::Draft)
        ->and($provider->city_id)->toBe($this->district->city_id)
        ->and($provider->service_radius_m)->toBe(10_000)
        ->and($provider->is_available)->toBeFalse()
        ->and($provider->verification)->toBe(ProviderVerification::Unverified)
        ->and($provider->search_text)->toContain('محمود')
        ->and($provider->prices()->pluck('sort_order')->all())->toBe([1, 2])
        ->and(DB::table('provider_prices')->orderBy('sort_order')->pluck('price_from')->all())->toBe([10000, 15050])
        ->and(DB::table('provider_prices')->orderBy('sort_order')->pluck('price_to')->all())->toBe([null, 25075]);

    $response->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.allowed_actions', ['submit', 'archive'])
        ->assertJsonPath('data.editable', true)
        ->assertJsonPath('data.location', ['lat' => 30.370512, 'lng' => 30.508531, 'exact' => true])
        ->assertJsonPath('data.service_radius_km', 10)
        ->assertJsonPath('data.is_available', false)
        ->assertJsonPath('data.verified', false)
        ->assertJsonPath('data.verification.status', 'unverified')
        ->assertJsonPath('data.rating', ['average' => null, 'count' => 0])
        ->assertJsonPath('data.trades.0', ['id' => $this->plumber->id, 'slug' => 'plumber', 'name' => 'سباك', 'icon' => $this->plumber->icon, 'is_primary' => true])
        ->assertJsonPath('data.trades.1.is_primary', false)
        ->assertJsonPath('data.prices.0.price_from', ['amount' => '100.00', 'currency' => 'EGP'])
        ->assertJsonPath('data.prices.0.price_to', null)
        ->assertJsonPath('data.prices.1.price_from', ['amount' => '150.50', 'currency' => 'EGP'])
        ->assertJsonPath('data.prices.1.price_to', ['amount' => '250.75', 'currency' => 'EGP'])
        ->assertJsonPath('data.prices.1.unit', 'job');
});

it('sends the profile to review at once with submit, and logs the move as the owner\'s', function (): void {
    $this->postJson('/api/v1/me/provider', newProfile(['submit' => true]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending_review')
        ->assertJsonPath('data.allowed_actions', ['archive']);

    $entry = Activity::query()->where('log_name', ContentLog::NAME)->sole();

    expect($entry->event)->toBe('submit')
        ->and($entry->causer_id)->toBe($this->owner->id)
        ->and($entry->subject_type)->toBe('provider');
});

it('attaches the picture and the work photos from the craftsman\'s own uploads, in order', function (): void {
    [$avatar, $first, $second] = craftsmanUploads($this->owner, 3);

    $response = $this->postJson('/api/v1/me/provider', newProfile(['avatar' => $avatar, 'work_photos' => [$second, $first]]))->assertCreated();

    $provider = Provider::query()->sole();

    expect($provider->getMedia(Provider::AVATAR))->toHaveCount(1)
        ->and($provider->getMedia(Provider::WORK))->toHaveCount(2)
        ->and(PendingUpload::query()->count())->toBe(0);

    $response->assertJsonCount(2, 'data.work_photos')
        ->assertJsonPath('data.avatar.id', $provider->getFirstMedia(Provider::AVATAR)?->getKey())
        ->assertJsonStructure(['data' => ['avatar' => ['id', 'thumb_url', 'large_url', 'width', 'height', 'processing']]]);
});

it('never takes the status, the owner, the badge, the rating or availability from the craftsman', function (): void {
    $other = User::factory()->create();

    $this->postJson('/api/v1/me/provider', newProfile([
        'status' => 'published', 'user_id' => $other->id, 'verification' => 'verified', 'is_available' => true,
        'rating_sum' => 500, 'rating_count' => 100, 'jobs_done' => 99, 'published_at' => now()->toIso8601String(),
    ]))->assertCreated();

    $provider = Provider::query()->sole();

    expect($provider->status)->toBe(ContentStatus::Draft)
        ->and($provider->user_id)->toBe($this->owner->id)
        ->and($provider->verification)->toBe(ProviderVerification::Unverified)
        ->and($provider->is_available)->toBeFalse()
        ->and($provider->rating_sum)->toBe(0)
        ->and($provider->jobs_done)->toBe(0)
        ->and($provider->published_at)->toBeNull();

    $this->patchJson('/api/v1/me/provider', ['is_available' => true, 'verification' => 'verified', 'status' => 'published', 'jobs_done' => 5])->assertOk();

    expect($provider->refresh()->is_available)->toBeFalse()
        ->and($provider->verification)->toBe(ProviderVerification::Unverified)
        ->and($provider->status)->toBe(ContentStatus::Draft)
        ->and($provider->jobs_done)->toBe(0);
});

it('needs a confirmed phone number', function (): void {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/me/provider', newProfile())
        ->assertForbidden()
        ->assertJsonPath('code', 'phone_required');

    expect(Provider::query()->count())->toBe(0);
});

it('allows one profile per account, and says where the existing one stands', function (ContentStatus $status): void {
    ownProfile($status);

    $this->postJson('/api/v1/me/provider', newProfile(['display_name' => 'ملف تاني']))
        ->assertConflict()
        ->assertJsonPath('code', 'provider_exists')
        ->assertJsonPath('message', 'عندك ملف صنايعي بالفعل.')
        ->assertJsonPath('errors.status', $status->value);

    expect(Provider::query()->count())->toBe(1);
})->with([ContentStatus::Draft, ContentStatus::Published, ContentStatus::Archived]);

it('refuses a profile that is not valid, in Arabic', function (array $overrides, string $field): void {
    $this->postJson('/api/v1/me/provider', newProfile($overrides))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors([$field]);

    expect(Provider::query()->count())->toBe(0);
})->with([
    'no name' => [['display_name' => ''], 'display_name'],
    'no trades' => [['trade_ids' => []], 'trade_ids'],
    'six trades' => fn (): array => [['trade_ids' => Trade::factory()->count(6)->create()->modelKeys()], 'trade_ids'],
    'an unknown trade' => [['trade_ids' => ['019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'], 'primary_trade_id' => '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'], 'trade_ids.0'],
    'an inactive trade' => fn (): array => [['trade_ids' => [$id = Trade::factory()->create(['is_active' => false])->id], 'primary_trade_id' => $id], 'trade_ids.0'],
    'the same trade twice' => fn (): array => [['trade_ids' => [test()->plumber->id, test()->plumber->id]], 'trade_ids.0'],
    'a primary outside the trades' => fn (): array => [['primary_trade_id' => Trade::factory()->create()->id], 'primary_trade_id'],
    'no primary' => [['primary_trade_id' => null], 'primary_trade_id'],
    'no radius' => [['service_radius_km' => null], 'service_radius_km'],
    'a radius under 1 km' => [['service_radius_km' => 0], 'service_radius_km'],
    'a radius over 30 km' => [['service_radius_km' => 31], 'service_radius_km'],
    'no pin' => [['lat' => null, 'lng' => null], 'lat'],
    'a pin off the globe' => [['lat' => 91], 'lat'],
    'an unknown district' => [['district_id' => '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'], 'district_id'],
    'a price with three decimals' => [['prices' => [['label' => 'المعاينة', 'price_from' => '100.123', 'unit' => 'visit']]], 'prices.0.price_from'],
    'a price as a float with a long tail' => [['prices' => [['label' => 'المعاينة', 'price_from' => 0.1 + 0.2, 'unit' => 'visit']]], 'prices.0.price_from'],
    'a price line without a label' => [['prices' => [['price_from' => '100', 'unit' => 'visit']]], 'prices.0.label'],
    'an unknown unit' => [['prices' => [['label' => 'المعاينة', 'price_from' => '100', 'unit' => 'day']]], 'prices.0.unit'],
    'a range that runs downward' => [['prices' => [['label' => 'المعاينة', 'price_from' => '300', 'price_to' => '200', 'unit' => 'visit']]], 'prices.0.price_to'],
    'twenty-one price lines' => [['prices' => array_fill(0, 21, ['label' => 'خدمة', 'price_from' => '100', 'unit' => 'job'])], 'prices'],
    'a negative experience' => [['years_experience' => -1], 'years_experience'],
]);

it('writes the validation messages in Arabic', function (): void {
    $errors = $this->postJson('/api/v1/me/provider', newProfile(['service_radius_km' => 31, 'prices' => [['label' => 'المعاينة', 'price_from' => '300', 'price_to' => '200', 'unit' => 'visit']]]))
        ->assertUnprocessable()
        ->json('errors');

    expect($errors)->toBe([
        'service_radius_km' => ['يجب أن تكون قيمة حقل نطاق الشغل مساوية أو أصغر من 30.'],
        'prices.0.price_to' => ['السعر الأعلى لازم يكون أكبر من أو يساوي السعر الأقل.'],
    ]);
});

it('accepts a price line with no price, and a range whose two ends are equal', function (): void {
    $this->postJson('/api/v1/me/provider', newProfile(['prices' => [
        ['label' => 'حسب المعاينة', 'unit' => 'job'],
        ['label' => 'الزيارة', 'price_from' => '100', 'price_to' => '100', 'unit' => 'visit'],
    ]]))->assertCreated()
        ->assertJsonPath('data.prices.0.price_from', null)
        ->assertJsonPath('data.prices.1.price_to.amount', '100.00');
});

it('refuses someone else\'s uploads, and creates nothing', function (): void {
    $theirs = craftsmanUploads(User::factory()->create(), 1);

    $this->postJson('/api/v1/me/provider', newProfile(['work_photos' => $theirs]))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'upload_not_available');

    $this->postJson('/api/v1/me/provider', newProfile(['avatar' => $theirs[0]]))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'upload_not_available');

    expect(Provider::query()->count())->toBe(0)
        ->and(DB::table('provider_trades')->count())->toBe(0)
        ->and(PendingUpload::query()->count())->toBe(1);
});

it('shows the craftsman their own profile, and answers 404 to an account without one', function (): void {
    $this->getJson('/api/v1/me/provider')->assertNotFound()->assertJsonPath('code', 'not_found');
    $this->patchJson('/api/v1/me/provider', ['bio' => 'نبذة'])->assertNotFound();
    $this->postJson('/api/v1/me/provider/submit')->assertNotFound();

    $provider = ownProfile(ContentStatus::Rejected);
    $provider->forceFill(['rejection_reason' => 'الصور مش واضحة.'])->save();

    $this->getJson('/api/v1/me/provider')
        ->assertOk()
        ->assertJsonPath('data.id', $provider->id)
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.rejection_reason', 'الصور مش واضحة.')
        ->assertJsonPath('data.location.exact', true)
        ->assertJsonPath('data.allowed_actions', ['archive']);
});

it('keeps a published profile public when only what the rule names changes', function (array $changes): void {
    $provider = ownProfile();

    $this->patchJson('/api/v1/me/provider', $changes)->assertOk()->assertJsonPath('data.status', 'published');

    expect($provider->refresh()->status)->toBe(ContentStatus::Published)
        ->and($provider->changed_since_review)->toBeFalse()
        ->and(Activity::query()->where('event', ContentLog::EDIT)->count())->toBe(0);
})->with([
    'the price list' => [['prices' => [['label' => 'المعاينة', 'price_from' => '120', 'unit' => 'visit']]]],
    'an emptied price list' => [['prices' => []]],
    'the service radius' => [['service_radius_km' => 25]],
    'both' => [['service_radius_km' => 5, 'prices' => [['label' => 'ساعة العمل', 'price_from' => '200', 'unit' => 'hour']]]],
]);

it('writes the new price list in its order', function (): void {
    $provider = ownProfile();

    $this->patchJson('/api/v1/me/provider', ['service_radius_km' => 30, 'prices' => [
        ['label' => 'ساعة العمل', 'price_from' => '200', 'unit' => 'hour'],
        ['label' => 'المعاينة', 'price_from' => '120.25', 'unit' => 'visit'],
        ['label' => 'تركيب المتر', 'price_from' => '90', 'price_to' => '150', 'unit' => 'square_meter'],
    ]])->assertOk()->assertJsonPath('data.prices.1.price_from.amount', '120.25');

    $prices = $provider->prices()->get();

    expect($provider->refresh()->service_radius_m)->toBe(30_000)
        ->and($prices->pluck('label')->all())->toBe(['ساعة العمل', 'المعاينة', 'تركيب المتر'])
        ->and($prices->map(fn (ProviderPrice $price): PriceUnit => $price->unit)->all())->toBe([PriceUnit::Hour, PriceUnit::Visit, PriceUnit::SquareMeter])
        ->and($prices[2]->price_to?->isEqualTo(Money::of(150, 'EGP')))->toBeTrue();
});

it('sends a published profile back to review when anything else changes, and logs the edit', function (Closure $changes): void {
    $provider = ownProfile();

    $this->patchJson('/api/v1/me/provider', $changes())->assertOk()->assertJsonPath('data.status', 'pending_review');

    $entry = Activity::query()->where('event', ContentLog::EDIT)->sole();

    expect($provider->refresh()->status)->toBe(ContentStatus::PendingReview)
        ->and($provider->published_at)->not->toBeNull()
        ->and($entry->log_name)->toBe(ContentLog::NAME)
        ->and($entry->attribute_changes?->get('old'))->toBe(['status' => 'published'])
        ->and($entry->attribute_changes?->get('attributes'))->toBe(['status' => 'pending_review']);
})->with([
    'the name' => [fn (): array => ['display_name' => 'الأسطى محمود للسباكة']],
    'the bio' => [fn (): array => ['bio' => 'شغل نضيف وبضمان.']],
    'a removed bio' => [fn (): array => ['bio' => null]],
    'the years' => [fn (): array => ['years_experience' => 20]],
    'the pin' => [fn (): array => ['lat' => 30.38, 'lng' => 30.51]],
    'the district' => [fn (): array => ['district_id' => District::factory()->for(City::factory())->create()->id]],
    'a trade more' => [fn (): array => ['trade_ids' => [test()->plumber->id, test()->electrician->id, Trade::factory()->create()->id], 'primary_trade_id' => test()->plumber->id]],
    'a trade less' => [fn (): array => ['trade_ids' => [test()->plumber->id], 'primary_trade_id' => test()->plumber->id]],
    'another primary trade' => [fn (): array => ['trade_ids' => [test()->plumber->id, test()->electrician->id], 'primary_trade_id' => test()->electrician->id]],
    'a new work photo' => [fn (): array => ['work_photos' => craftsmanUploads(test()->owner, 1)]],
    'a new picture' => [fn (): array => ['avatar' => craftsmanUploads(test()->owner, 1)[0]]],
    'prices with the name' => [fn (): array => ['prices' => [], 'display_name' => 'اسم جديد للملف']],
]);

it('moves the district\'s city with it, and one primary trade stays', function (): void {
    $provider = ownProfile();
    $elsewhere = District::factory()->for(City::factory())->create();

    $this->patchJson('/api/v1/me/provider', [
        'district_id' => $elsewhere->id,
        'trade_ids' => [$this->electrician->id, $this->plumber->id],
        'primary_trade_id' => $this->electrician->id,
    ])->assertOk()
        ->assertJsonPath('data.trades.0.id', $this->electrician->id)
        ->assertJsonPath('data.trades.0.is_primary', true)
        ->assertJsonPath('data.trades.1.is_primary', false);

    expect($provider->refresh()->city_id)->toBe($elsewhere->city_id)
        ->and(DB::table('provider_trades')->where('provider_id', $provider->id)->where('is_primary', true)->pluck('trade_id')->all())->toBe([$this->electrician->id]);
});

it('needs the trades and their primary together', function (): void {
    ownProfile();

    $this->patchJson('/api/v1/me/provider', ['trade_ids' => [$this->plumber->id]])->assertUnprocessable()->assertJsonValidationErrors(['primary_trade_id']);
    $this->patchJson('/api/v1/me/provider', ['primary_trade_id' => $this->plumber->id])->assertUnprocessable()->assertJsonValidationErrors(['trade_ids']);
    $this->patchJson('/api/v1/me/provider', ['lat' => 30.4])->assertUnprocessable()->assertJsonValidationErrors(['lng']);
});

it('keeps a published profile public when photos are removed or moved, and deletes the removed files', function (): void {
    [$avatar, $first, $second, $third] = craftsmanUploads($this->owner, 4);
    $provider = ownProfile(ContentStatus::Published, ['avatar' => $avatar, 'work_photos' => [$first, $second, $third]]);
    $photos = $provider->getMedia(Provider::WORK)->map(fn ($media): string => (string) $media->getKey())->all();
    $removed = Media::query()->findOrFail($photos[1]);
    $removedPath = $removed->getPathRelativeToRoot();

    Storage::disk('local')->assertExists($removedPath);

    $this->patchJson('/api/v1/me/provider', ['work_photos' => [$photos[2], $photos[0]], 'avatar' => null])
        ->assertOk()
        ->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.avatar', null)
        ->assertJsonPath('data.work_photos.0.id', $photos[2])
        ->assertJsonPath('data.work_photos.1.id', $photos[0]);

    Storage::disk('local')->assertMissing($removedPath);

    expect($provider->refresh()->status)->toBe(ContentStatus::Published)
        ->and(Media::query()->whereKey($photos[1])->exists())->toBeFalse()
        ->and($provider->getMedia(Provider::AVATAR))->toHaveCount(0);
});

it('changes nothing, and logs nothing, when the edit repeats what is there', function (): void {
    [$photo] = craftsmanUploads($this->owner, 1);
    $provider = ownProfile(ContentStatus::Published, ['work_photos' => [$photo]]);
    $updatedAt = $provider->updated_at;

    $this->travel(5)->minutes();

    $this->patchJson('/api/v1/me/provider', [
        ...newProfile(),
        'work_photos' => [$provider->getFirstMedia(Provider::WORK)?->getKey()],
    ])->assertOk()->assertJsonPath('data.status', 'published');

    expect($provider->refresh()->updated_at?->equalTo($updatedAt))->toBeTrue()
        ->and(Activity::query()->where('event', ContentLog::EDIT)->count())->toBe(0);
});

it('marks a paused profile as changed only by an edit that needs review, so resuming goes through review', function (): void {
    $provider = ownProfile(ContentStatus::Paused);

    $this->patchJson('/api/v1/me/provider', ['service_radius_km' => 20])->assertOk()->assertJsonPath('data.changed_since_review', false);
    $this->postJson('/api/v1/me/provider/resume')->assertOk()->assertJsonPath('data.status', 'published');

    $this->postJson('/api/v1/me/provider/pause')->assertOk()->assertJsonPath('data.status', 'paused');
    $this->patchJson('/api/v1/me/provider', ['bio' => 'نبذة جديدة خالص.'])->assertOk()
        ->assertJsonPath('data.status', 'paused')
        ->assertJsonPath('data.changed_since_review', true);
    $this->postJson('/api/v1/me/provider/resume')->assertOk()->assertJsonPath('data.status', 'pending_review');

    expect($provider->refresh()->changed_since_review)->toBeFalse();
});

it('lets a rejected profile go back to review only after an edit, any edit', function (): void {
    ownProfile(ContentStatus::Rejected);

    $this->postJson('/api/v1/me/provider/submit')
        ->assertConflict()
        ->assertJsonPath('code', 'action_not_allowed')
        ->assertJsonPath('errors.allowed_actions', ['archive']);

    $this->patchJson('/api/v1/me/provider', ['service_radius_km' => 12])->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.allowed_actions', ['submit', 'archive']);

    $this->postJson('/api/v1/me/provider/submit')->assertOk()->assertJsonPath('data.status', 'pending_review');
});

it('does not edit a closed profile', function (): void {
    $provider = ownProfile(ContentStatus::Archived);

    $this->patchJson('/api/v1/me/provider', ['bio' => 'رجعت تاني.'])
        ->assertConflict()
        ->assertJsonPath('code', 'not_editable');

    $this->getJson('/api/v1/me/provider')->assertOk()->assertJsonPath('data.editable', false)->assertJsonPath('data.allowed_actions', []);

    expect($provider->refresh()->bio)->toBe('تركيب وصيانة الأدوات الصحية وكشف التسريبات.');
});

it('moves the profile through each of the owner\'s endpoints', function (): void {
    ownProfile(ContentStatus::Draft);

    $this->postJson('/api/v1/me/provider/submit')->assertOk()->assertJsonPath('data.status', 'pending_review');
    $this->postJson('/api/v1/me/provider/pause')->assertConflict()->assertJsonPath('errors.allowed_actions', ['archive']);

    Provider::query()->sole()->forceFill(['status' => ContentStatus::Published])->save();

    $this->postJson('/api/v1/me/provider/pause')->assertOk()->assertJsonPath('data.status', 'paused')->assertJsonPath('data.allowed_actions', ['resume', 'archive']);
    $this->postJson('/api/v1/me/provider/resume')->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.allowed_actions', ['pause', 'archive']);
    $this->postJson('/api/v1/me/provider/archive')->assertOk()->assertJsonPath('data.status', 'archived')->assertJsonPath('data.allowed_actions', []);
    $this->postJson('/api/v1/me/provider/resume')->assertConflict()->assertJsonPath('code', 'action_not_allowed');
});

it('has no sold or rented for a craftsman', function (): void {
    ownProfile();

    $this->getJson('/api/v1/me/provider')->assertJsonPath('data.allowed_actions', ['pause', 'archive']);
    $this->postJson('/api/v1/me/provider/sold')->assertNotFound();
    $this->postJson('/api/v1/me/provider/rented')->assertNotFound();
});

it('keeps guests out of every craftsman\'s own endpoint', function (string $method, string $path): void {
    app('auth')->forgetGuards();

    $this->json($method, "/api/v1/{$path}")->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
})->with([
    ['GET', 'me/provider'], ['POST', 'me/provider'], ['PATCH', 'me/provider'], ['POST', 'me/provider/submit'], ['POST', 'me/provider/pause'],
    ['POST', 'me/provider/resume'], ['POST', 'me/provider/archive'], ['POST', 'me/provider/verification'],
]);
