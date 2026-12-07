<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Media\Support\MediaConversions;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Notifications\Data\PushMessage;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\RealEstate\Enums\PropertyPurpose;
use App\Domains\RealEstate\Enums\RentPeriod;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use App\Domains\Web\Enums\ShareKind;
use App\Domains\Web\Support\ShareLinks;
use Brick\Money\Money;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Images;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->city = City::factory()->create();
    $this->district = District::factory()->for($this->city)->create(['name_ar' => 'الحي الثاني']);
});

it('gives a property\'s share link with a ready message, to a guest', function (): void {
    $flat = Property::factory()->published()->recycle($this->city)->recycle($this->district)->create([
        'purpose' => PropertyPurpose::Rent, 'rent_period' => RentPeriod::Monthly, 'title' => 'شقة للإيجار 3 غرف', 'price' => Money::of(6500, 'EGP'),
    ]);
    $photo = app(AddImage::class)->handle($flat, Property::PHOTOS, Images::file(Images::jpeg()));
    $url = url("/p/{$flat->id}");

    $this->getJson("/api/v1/properties/{$flat->id}/share")
        ->assertOk()
        ->assertExactJson(['data' => [
            'url' => $url,
            'title' => 'شقة للإيجار 3 غرف',
            'text' => "شقة للإيجار 3 غرف\n6,500 جنيه / شهري · الحي الثاني\nشوف التفاصيل على «عاوز إيه»:\n{$url}",
            'image_url' => $photo->refresh()->getUrl(MediaConversions::SHARE),
        ]]);
});

it('gives the share link of a craftsman, a place and a used item', function (): void {
    $craftsman = Provider::factory()->published()->withTrade(Trade::factory()->create(['name_ar' => 'سباك']))->recycle($this->city)->recycle($this->district)->create(['display_name' => 'الأسطى محمود']);
    $place = Place::factory()->published()->recycle($this->city)->recycle($this->district)->create(['name' => 'صيدلية الشفاء', 'place_category_id' => PlaceCategory::factory()->create(['name_ar' => 'صيدليات'])->id]);
    $item = UsedItem::factory()->published()->recycle($this->city)->recycle($this->district)->create(['title' => 'غسالة', 'price' => Money::of(4500, 'EGP'), 'negotiable' => false]);

    $this->getJson("/api/v1/providers/{$craftsman->id}/share")->assertOk()
        ->assertJsonPath('data.url', url("/c/{$craftsman->id}"))
        ->assertJsonPath('data.text', "الأسطى محمود\nسباك · الحي الثاني\nشوف التفاصيل على «عاوز إيه»:\n".url("/c/{$craftsman->id}"))
        ->assertJsonPath('data.image_url', url('/share-default.jpg'));
    $this->getJson("/api/v1/places/{$place->id}/share")->assertOk()
        ->assertJsonPath('data.url', url("/s/{$place->id}"))
        ->assertJsonPath('data.text', "صيدلية الشفاء\nصيدليات · الحي الثاني\nشوف التفاصيل على «عاوز إيه»:\n".url("/s/{$place->id}"));
    $this->getJson("/api/v1/used-items/{$item->id}/share")->assertOk()
        ->assertJsonPath('data.url', url("/u/{$item->id}"))
        ->assertJsonPath('data.text', "غسالة\n4,500 جنيه · الحي الثاني\nشوف التفاصيل على «عاوز إيه»:\n".url("/u/{$item->id}"));
});

it('has no share link for what is not published, not even for its owner', function (ContentStatus $status): void {
    $owner = User::factory()->withPhone()->create();
    $flat = Property::factory()->for($owner)->recycle($this->city)->recycle($this->district)->create(['status' => $status, 'published_at' => null]);

    $this->getJson("/api/v1/properties/{$flat->id}/share")->assertNotFound()->assertJsonPath('code', 'not_found');

    $this->actingAs($owner, 'sanctum');
    $this->getJson("/api/v1/properties/{$flat->id}")->assertOk();
    $this->getJson("/api/v1/properties/{$flat->id}/share")->assertNotFound()->assertJsonPath('code', 'not_found');
})->with([ContentStatus::Draft, ContentStatus::PendingReview, ContentStatus::Rejected, ContentStatus::Archived]);

it('answers not found for a share link of an unknown id', function (string $path): void {
    $this->getJson($path)->assertNotFound()->assertJsonPath('code', 'not_found');
})->with([
    '/api/v1/properties/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d/share',
    '/api/v1/providers/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d/share',
    '/api/v1/places/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d/share',
    '/api/v1/used-items/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d/share',
]);

it('builds the pages\' addresses on this server and the app\'s on the PWA\'s address', function (): void {
    config(['awez.web.app_url' => 'https://app.awezeh.com/']);

    expect(array_map(fn (ShareKind $kind): string => ShareLinks::inApp($kind, 'ID'), ShareKind::cases()))->toBe([
        'https://app.awezeh.com/properties/ID', 'https://app.awezeh.com/providers/ID', 'https://app.awezeh.com/places/ID', 'https://app.awezeh.com/used-items/ID',
    ])
        ->and(array_map(fn (ShareKind $kind): string => ShareLinks::page($kind, 'ID'), ShareKind::cases()))
        ->toBe([url('/p/ID'), url('/c/ID'), url('/s/ID'), url('/u/ID')]);
});

it('sends a push a service worker can show and open: strings only, with the app\'s route', function (): void {
    $message = new PushMessage('حجزك اتأكد', 'معاد المعاينة بكرة الساعة 5.', 'booking_confirmed', '019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d', '/bookings/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d', '019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e');
    $payload = $message->payload();

    // A web push carries at most 4 KB, and FCM's data payload is strings only. The service
    // worker opens `route` on the PWA's address and may use `notification_id` as the tag.
    expect($payload)->toHaveKeys(['kind', 'id', 'route', 'notification_id'])
        ->and(array_filter($payload, fn (mixed $value): bool => ! is_string($value)))->toBe([])
        ->and($payload['route'])->toStartWith('/')
        ->and(strlen((string) json_encode(['notification' => ['title' => $message->title, 'body' => $message->body], 'data' => $payload])))->toBeLessThan(4096);
});
