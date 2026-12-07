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
use App\Domains\Places\Models\OpeningHour;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Images;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->district = District::factory()->for(City::factory())->create();
    $this->category = PlaceCategory::factory()->create(['name_ar' => 'صيدليات', 'slug' => 'pharmacies']);
    $this->owner = User::factory()->withPhone()->create();
    Sanctum::actingAs($this->owner);
    // Friday 2026-12-04, 13:00 in Cairo.
    $this->travelTo(CarbonImmutable::parse('2026-12-04 11:00:00', 'UTC'));
});

/**
 * @return list<string> ids of new pending uploads
 */
function placeUploads(User $user, int $count): array
{
    return array_map(fn (): string => app(StoreUpload::class)->handle($user, Images::file(Images::jpeg()))->id, range(1, $count));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function newPlace(array $overrides = []): array
{
    return [
        'name' => 'صيدلية الشفاء',
        'description' => 'صيدلية ومستلزمات طبية.',
        'category_id' => test()->category->id,
        'district_id' => test()->district->id,
        'address_note' => 'بجوار البنك الأهلي',
        'lat' => 30.370512,
        'lng' => 30.508531,
        'phone' => '048 260 1234',
        'whatsapp' => '01012345678',
        'delivers' => true,
        'hours' => [
            ['weekday' => 5, 'opens_at' => '09:00', 'closes_at' => '15:00'],
            ['weekday' => 5, 'opens_at' => '17:00', 'closes_at' => '02:00'],
        ],
        ...$overrides,
    ];
}

/**
 * The signed-in owner's place, made through the API and put in a status.
 *
 * @param  array<string, mixed>  $overrides
 */
function ownPlace(ContentStatus $status = ContentStatus::Published, array $overrides = []): Place
{
    $id = test()->postJson('/api/v1/places', newPlace($overrides))->assertCreated()->json('data.id');
    $place = Place::query()->findOrFail($id);
    $place->forceFill(['status' => $status, 'published_at' => $status === ContentStatus::Draft ? null : now()])->save();

    return $place->refresh();
}

it('creates a place as a draft with its numbers, the exact pin and the week\'s hours', function (): void {
    $response = $this->postJson('/api/v1/places', newPlace())->assertCreated();

    $response
        ->assertJsonPath('data.name', 'صيدلية الشفاء')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.allowed_actions', ['submit', 'archive'])
        ->assertJsonPath('data.editable', true)
        ->assertJsonPath('data.location', ['lat' => 30.370512, 'lng' => 30.508531, 'exact' => true])
        ->assertJsonPath('data.phone', '+20482601234')
        ->assertJsonPath('data.whatsapp', '+201012345678')
        ->assertJsonPath('data.delivers', true)
        ->assertJsonPath('data.claimable', false)
        ->assertJsonPath('data.published_at', null)
        ->assertJsonPath('data.hours', [['weekday' => 5, 'opens_at' => '09:00', 'closes_at' => '15:00'], ['weekday' => 5, 'opens_at' => '17:00', 'closes_at' => '02:00']])
        ->assertJsonPath('data.opening.is_open', true)
        ->assertJsonPath('data.opening.label', 'يقفل 3:00 م');

    $place = Place::query()->sole();
    expect($place->user_id)->toBe($this->owner->id)
        ->and($place->city_id)->toBe($this->district->city_id)
        ->and($place->status)->toBe(ContentStatus::Draft)
        ->and($place->search_text)->toContain('صيدليه');
});

it('sends a new place to review at once when asked, and nobody else sees it until approved', function (): void {
    $id = $this->postJson('/api/v1/places', newPlace(['submit' => true]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending_review')
        ->assertJsonPath('data.allowed_actions', ['archive'])
        ->json('data.id');

    $this->getJson('/api/v1/places')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/places/{$id}")->assertOk();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson("/api/v1/places/{$id}")->assertNotFound();
});

it('attaches the logo, the cover and the photos from the owner\'s uploads', function (): void {
    [$logo, $cover, $one, $two] = placeUploads($this->owner, 4);

    $response = $this->postJson('/api/v1/places', newPlace(['logo' => $logo, 'cover' => $cover, 'photos' => [$two, $one]]))->assertCreated();

    $place = Place::query()->sole();
    expect($place->getMedia(Place::LOGO))->toHaveCount(1)
        ->and($place->getMedia(Place::COVER))->toHaveCount(1)
        ->and($place->getMedia(Place::PHOTOS))->toHaveCount(2)
        ->and($response->json('data.logo.id'))->toBeString()
        ->and($response->json('data.cover.id'))->toBeString()
        ->and($response->json('data.photos'))->toHaveCount(2)
        ->and(PendingUpload::query()->count())->toBe(0);
});

it('never takes the status, the owner or the review from the request', function (): void {
    $other = User::factory()->create();

    $this->postJson('/api/v1/places', newPlace([
        'status' => 'published', 'user_id' => $other->id, 'published_at' => now()->toIso8601String(), 'reviewed_by' => $other->id, 'city_id' => City::factory()->create()->id,
    ]))->assertCreated()->assertJsonPath('data.status', 'draft');

    $place = Place::query()->sole();
    expect($place->user_id)->toBe($this->owner->id)
        ->and($place->published_at)->toBeNull()
        ->and($place->reviewed_by)->toBeNull()
        ->and($place->city_id)->toBe($this->district->city_id);
});

it('needs a confirmed phone number to add a place', function (): void {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/places', newPlace())->assertForbidden()->assertJsonPath('code', 'phone_required');

    expect(Place::query()->count())->toBe(0);
});

it('refuses someone else\'s upload, leaving nothing behind', function (): void {
    [$theirs] = placeUploads(User::factory()->create(), 1);

    $this->postJson('/api/v1/places', newPlace(['logo' => $theirs]))->assertUnprocessable()->assertJsonPath('code', 'upload_not_available');

    expect(Place::query()->count())->toBe(0)->and(OpeningHour::query()->count())->toBe(0);
});

it('refuses an invalid place with messages in Arabic', function (array $overrides, string $field): void {
    $response = $this->postJson('/api/v1/places', newPlace($overrides))->assertUnprocessable()->assertJsonPath('code', 'validation_failed');

    expect($response->json('errors')[$field][0] ?? null)->toBeString()->toMatch('/\p{Arabic}/u')
        ->and(Place::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => ''], 'name'],
    'a long name' => [['name' => str_repeat('ا', 121)], 'name'],
    'no category' => [['category_id' => null], 'category_id'],
    'an unknown category' => [['category_id' => '019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d'], 'category_id'],
    'no district' => [['district_id' => null], 'district_id'],
    'no pin' => [['lat' => null], 'lat'],
    'a pin off the map' => [['lat' => 95], 'lat'],
    'a phone that is not Egyptian' => [['phone' => '+1 202 555 0100'], 'phone'],
    'a landline for WhatsApp' => [['whatsapp' => '0482601234'], 'whatsapp'],
    'a weekday that does not exist' => [['hours' => [['weekday' => 7, 'opens_at' => '09:00', 'closes_at' => '10:00']]], 'hours.0.weekday'],
    'a time that is not one' => [['hours' => [['weekday' => 1, 'opens_at' => '9am', 'closes_at' => '10:00']]], 'hours.0.opens_at'],
    'a shift without its end' => [['hours' => [['weekday' => 1, 'opens_at' => '09:00']]], 'hours.0.closes_at'],
    'a photo twice' => [['photos' => ['a', 'a']], 'photos.0'],
]);

it('refuses a category that is switched off', function (): void {
    $off = PlaceCategory::factory()->create(['is_active' => false]);

    $this->postJson('/api/v1/places', newPlace(['category_id' => $off->id]))->assertUnprocessable()->assertJsonValidationErrors('category_id');
});

it('refuses hours whose shifts overlap, on create and on replace', function (): void {
    $overlap = [['weekday' => 5, 'opens_at' => '18:00', 'closes_at' => '02:00'], ['weekday' => 6, 'opens_at' => '01:00', 'closes_at' => '10:00']];

    $this->postJson('/api/v1/places', newPlace(['hours' => $overlap]))->assertUnprocessable()->assertJsonPath('code', 'opening_hours_overlap');
    expect(Place::query()->count())->toBe(0);

    $place = ownPlace();
    $this->putJson("/api/v1/places/{$place->id}/hours", ['hours' => $overlap])->assertUnprocessable()->assertJsonPath('code', 'opening_hours_overlap');
    expect($place->openingHours()->count())->toBe(2);
});

it('replaces the week\'s hours without a review: a published place stays public', function (): void {
    $place = ownPlace();

    $this->putJson("/api/v1/places/{$place->id}/hours", ['hours' => [
        ['weekday' => 6, 'opens_at' => '00:00', 'closes_at' => '00:00'],
        ['weekday' => 5, 'opens_at' => '14:00', 'closes_at' => '23:30'],
    ]])
        ->assertOk()
        ->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.hours', [['weekday' => 5, 'opens_at' => '14:00', 'closes_at' => '23:30'], ['weekday' => 6, 'opens_at' => '00:00', 'closes_at' => '00:00']])
        ->assertJsonPath('data.opening.is_open', false)
        ->assertJsonPath('data.opening.label', 'يفتح 2:00 م');

    expect($place->refresh()->changed_since_review)->toBeFalse()
        ->and(Activity::query()->where('event', 'place_hours_set')->count())->toBe(0);

    // An empty week removes every shift.
    $this->putJson("/api/v1/places/{$place->id}/hours", ['hours' => []])->assertOk()->assertJsonPath('data.hours', [])->assertJsonPath('data.opening.is_open', null);
    $this->putJson("/api/v1/places/{$place->id}/hours", [])->assertUnprocessable()->assertJsonValidationErrors('hours');
});

it('keeps a published place public when only its numbers or delivery change', function (array $changes): void {
    $place = ownPlace();

    $this->patchJson("/api/v1/places/{$place->id}", $changes)->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.changed_since_review', false);

    expect($place->refresh()->status)->toBe(ContentStatus::Published);
})->with([
    'the phone' => [['phone' => '01111111111']],
    'no phone' => [['phone' => null]],
    'the WhatsApp number' => [['whatsapp' => '01222222222']],
    'delivery' => [['delivers' => false]],
    'all three' => [['phone' => '0482609999', 'whatsapp' => '01222222222', 'delivers' => false]],
]);

it('sends a published place back to review when what residents read changes', function (array $changes): void {
    $place = ownPlace();
    $other = District::factory()->for(City::factory())->create();
    $kind = PlaceCategory::factory()->create();
    $changes = array_map(fn (mixed $value): mixed => match ($value) {
        ':district' => $other->id,
        ':category' => $kind->id,
        default => $value,
    }, $changes);

    $this->patchJson("/api/v1/places/{$place->id}", $changes)->assertOk()->assertJsonPath('data.status', 'pending_review');

    $this->getJson('/api/v1/places')->assertJsonCount(0, 'data');
    $entry = Activity::query()->where('log_name', ContentLog::NAME)->where('event', 'edit')->sole();
    expect($entry->subject_id)->toBe($place->id)->and($entry->causer_id)->toBe($this->owner->id);
})->with([
    'the name' => [['name' => 'صيدلية الشفاء الجديدة']],
    'the description' => [['description' => 'وصف جديد.']],
    'the category' => [['category_id' => ':category']],
    'the district' => [['district_id' => ':district']],
    'the address' => [['address_note' => 'عنوان جديد']],
    'the pin' => [['lat' => 30.38, 'lng' => 30.51]],
    'a number with the name' => [['phone' => '01111111111', 'name' => 'اسم تاني']],
]);

it('follows the city of the new district', function (): void {
    $place = ownPlace(ContentStatus::Draft);
    $other = District::factory()->for(City::factory())->create();

    $this->patchJson("/api/v1/places/{$place->id}", ['district_id' => $other->id])->assertOk();

    expect($place->refresh()->city_id)->toBe($other->city_id);
});

it('keeps a published place public when photos are removed or reordered, and reviews it for a new one', function (): void {
    [$logo, $one, $two] = placeUploads($this->owner, 3);
    $place = ownPlace(ContentStatus::Published, ['logo' => $logo, 'photos' => [$one, $two]]);
    $photos = $place->getMedia(Place::PHOTOS)->pluck('id')->all();
    $logoId = $place->getFirstMedia(Place::LOGO)->id;
    $removed = Media::query()->findOrFail($photos[0]);

    $this->patchJson("/api/v1/places/{$place->id}", ['photos' => [$photos[1]], 'logo' => $logoId])->assertOk()->assertJsonPath('data.status', 'published')->assertJsonCount(1, 'data.photos');
    expect(Media::query()->whereKey($photos[0])->exists())->toBeFalse()
        ->and(Storage::disk('local')->exists($removed->getPathRelativeToRoot()))->toBeFalse();

    $this->patchJson("/api/v1/places/{$place->id}", ['logo' => null])->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.logo', null);

    [$new] = placeUploads($this->owner, 1);
    $this->patchJson("/api/v1/places/{$place->id}", ['photos' => [$photos[1], $new]])->assertOk()->assertJsonPath('data.status', 'pending_review')->assertJsonCount(2, 'data.photos');
});

it('reviews a published place again for a new logo or cover', function (string $field): void {
    $place = ownPlace();
    [$upload] = placeUploads($this->owner, 1);

    $this->patchJson("/api/v1/places/{$place->id}", [$field => $upload])->assertOk()->assertJsonPath('data.status', 'pending_review');
})->with(['logo', 'cover']);

it('refuses half a pin on an edit, and leaves the place where it was', function (array $half, string $missing): void {
    $place = ownPlace();
    $before = $place->location;

    $this->patchJson("/api/v1/places/{$place->id}", $half)->assertUnprocessable()->assertJsonValidationErrors($missing, 'errors');

    expect($place->refresh()->location)->toEqual($before);
})->with([
    'the latitude alone' => [['lat' => 30.2], 'lng'],
    'the longitude alone' => [['lng' => 30.5], 'lat'],
]);

it('changes nothing for an edit that changes nothing', function (): void {
    $place = ownPlace();

    $this->patchJson("/api/v1/places/{$place->id}", ['name' => 'صيدلية الشفاء', 'lat' => 30.370512, 'lng' => 30.508531, 'delivers' => true, 'whatsapp' => '01012345678'])
        ->assertOk()->assertJsonPath('data.status', 'published');
    $this->patchJson("/api/v1/places/{$place->id}", [])->assertOk()->assertJsonPath('data.status', 'published');

    expect(Activity::query()->where('event', 'edit')->count())->toBe(0);
});

it('lets a rejected place be sent again only after an edit, and remembers a paused one changed', function (): void {
    $rejected = ownPlace(ContentStatus::Rejected);
    $this->postJson("/api/v1/places/{$rejected->id}/submit")->assertConflict()->assertJsonPath('code', 'action_not_allowed');
    $this->patchJson("/api/v1/places/{$rejected->id}", ['delivers' => false])->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.allowed_actions', ['submit', 'archive']);
    $this->postJson("/api/v1/places/{$rejected->id}/submit")->assertOk()->assertJsonPath('data.status', 'pending_review');

    $paused = ownPlace(ContentStatus::Paused);
    $this->patchJson("/api/v1/places/{$paused->id}", ['name' => 'اسم جديد للمكان'])->assertOk()->assertJsonPath('data.status', 'paused')->assertJsonPath('data.changed_since_review', true);
    $this->postJson("/api/v1/places/{$paused->id}/resume")->assertOk()->assertJsonPath('data.status', 'pending_review');
});

it('does not edit a closed place, its hours included', function (): void {
    $place = ownPlace(ContentStatus::Archived);

    $this->patchJson("/api/v1/places/{$place->id}", ['delivers' => false])->assertConflict()->assertJsonPath('code', 'not_editable');
    $this->putJson("/api/v1/places/{$place->id}/hours", ['hours' => []])->assertConflict()->assertJsonPath('code', 'not_editable');

    expect($place->openingHours()->count())->toBe(2);
});

it('moves a place as its owner asks: submit, pause, resume, archive', function (): void {
    $place = ownPlace(ContentStatus::Draft);

    $this->postJson("/api/v1/places/{$place->id}/submit")->assertOk()->assertJsonPath('data.status', 'pending_review');
    $this->postJson("/api/v1/places/{$place->id}/pause")->assertConflict()->assertJsonPath('code', 'action_not_allowed')->assertJsonPath('errors.allowed_actions', ['archive']);

    $place->forceFill(['status' => ContentStatus::Published])->save();
    $this->postJson("/api/v1/places/{$place->id}/pause")->assertOk()->assertJsonPath('data.status', 'paused')->assertJsonPath('data.allowed_actions', ['resume', 'archive']);
    $this->postJson("/api/v1/places/{$place->id}/resume")->assertOk()->assertJsonPath('data.status', 'published');
    $this->postJson("/api/v1/places/{$place->id}/archive")->assertOk()->assertJsonPath('data.status', 'archived')->assertJsonPath('data.editable', false)->assertJsonPath('data.allowed_actions', []);

    expect(Activity::query()->where('log_name', ContentLog::NAME)->where('subject_id', $place->id)->pluck('event')->all())->toBe(['submit', 'pause', 'resume', 'archive']);
});

it('lists the owner\'s own places in every status, newest first, and nobody else\'s', function (): void {
    $draft = ownPlace(ContentStatus::Draft);
    $rejected = ownPlace(ContentStatus::Rejected);
    $rejected->forceFill(['rejection_reason' => 'الصور مش واضحة.'])->save();
    $published = ownPlace();
    Place::factory()->for(User::factory())->published()->create();
    Place::factory()->unclaimed()->published()->create();

    $this->getJson('/api/v1/me/places')->assertOk()
        ->assertJsonPath('data.*.id', [$published->id, $rejected->id, $draft->id])
        ->assertJsonPath('data.*.status', ['published', 'rejected', 'draft'])
        ->assertJsonPath('data.1.rejection_reason', 'الصور مش واضحة.')
        ->assertJsonPath('data.0.hours.0.weekday', 5)
        ->assertJsonPath('meta.per_page', 20);
});

it('asks guests to sign in on every owner route', function (string $method, string $path): void {
    $place = Place::factory()->published()->create();
    app('auth')->forgetGuards();

    $this->json($method, '/api/v1/'.str_replace('{place}', $place->id, $path))->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
})->with([
    ['GET', 'me/places'], ['GET', 'me/place-claims'], ['POST', 'places'], ['PATCH', 'places/{place}'],
    ['POST', 'places/{place}/submit'], ['POST', 'places/{place}/pause'], ['POST', 'places/{place}/resume'], ['POST', 'places/{place}/archive'],
    ['POST', 'places/{place}/claim'], ['PUT', 'places/{place}/hours'], ['POST', 'places/{place}/items'], ['PUT', 'places/{place}/items/order'],
    ['PATCH', 'places/{place}/items/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d'], ['DELETE', 'places/{place}/items/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d'],
    ['POST', 'places/{place}/offers'], ['PATCH', 'places/{place}/offers/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d'], ['DELETE', 'places/{place}/offers/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d'],
]);
