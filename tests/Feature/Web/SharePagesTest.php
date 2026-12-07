<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Media\Support\MediaConversions;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\RealEstate\Enums\Finishing;
use App\Domains\RealEstate\Enums\PropertyPurpose;
use App\Domains\RealEstate\Enums\PropertyType;
use App\Domains\RealEstate\Enums\RentPeriod;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Models\PropertyAgreement;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use App\Support\PhoneNumber;
use Brick\Money\Money;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Support\Images;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->withoutVite();
    // Livewire remembers, in a static, that an earlier test of this process drew a component, and
    // would add its script to the next HTML page: a real request starts clean.
    Livewire::flushState();
    $this->city = City::factory()->create(['name_ar' => 'مدينة السادات', 'slug' => 'sadat-city']);
    $this->district = District::factory()->for($this->city)->create(['name_ar' => 'الحي الثاني', 'slug' => 'second-district']);
});

/**
 * The content of a meta tag of the page, by its `property` or `name`.
 */
function metaOf(TestResponse $page, string $name): ?string
{
    $found = preg_match('/<meta (?:property|name)="'.preg_quote($name, '/').'" content="([^"]*)">/', (string) $page->getContent(), $match);

    return $found === 1 ? html_entity_decode($match[1], ENT_QUOTES) : null;
}

function rentedFlat(array $state = []): Property
{
    return Property::factory()->published()->recycle(test()->city)->recycle(test()->district)->create([
        'purpose' => PropertyPurpose::Rent, 'type' => PropertyType::Apartment, 'rent_period' => RentPeriod::Monthly,
        'title' => 'شقة للإيجار 3 غرف', 'description' => "الشقة في الدور التالت بأسانسير.\nقريبة من المدارس والمواصلات.",
        'price' => Money::of(6500, 'EGP'), 'area_m2' => 140, 'bedrooms' => 3, 'bathrooms' => 2, 'floor' => 3,
        'furnished' => false, 'finishing' => Finishing::Finished,
        ...$state,
    ]);
}

it('shows a published property with its facts, its preview tags and the way into the app', function (): void {
    $flat = rentedFlat();
    $photo = app(AddImage::class)->handle($flat, Property::PHOTOS, Images::file(Images::jpeg(1600, 1200)));
    app(AddImage::class)->handle($flat, Property::PHOTOS, Images::file(Images::jpeg()));
    $url = url("/p/{$flat->id}");

    $page = $this->get("/p/{$flat->id}")
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=utf-8')
        ->assertHeader('Cache-Control', 'max-age=300, public')
        ->assertSee('<html lang="ar" dir="rtl">', false)
        ->assertSee('<title>شقة للإيجار 3 غرف | عاوز إيه</title>', false)
        ->assertSee('<link rel="canonical" href="'.$url.'">', false)
        ->assertSeeInOrder(['<h1>شقة للإيجار 3 غرف</h1>', '6,500 جنيه / شهري', 'الحي الثاني', 'شقة للإيجار', '140 م²', 'متشطب', 'الشقة في الدور التالت بأسانسير.'], false)
        ->assertSee('<a href="https://app.awez.test/properties/'.$flat->id.'">افتح في عاوز إيه</a>', false)
        ->assertDontSee('بوساطة عاوز إيه')
        ->assertDontSee('<script', false);

    $image = $photo->refresh()->getUrl(MediaConversions::SHARE);

    expect(metaOf($page, 'og:title'))->toBe('شقة للإيجار 3 غرف')
        ->and(metaOf($page, 'og:description'))->toBe('6,500 جنيه / شهري · الحي الثاني — الشقة في الدور التالت بأسانسير. قريبة من المدارس والمواصلات.')
        ->and(metaOf($page, 'description'))->toBe(metaOf($page, 'og:description'))
        ->and(metaOf($page, 'og:url'))->toBe($url)
        ->and(metaOf($page, 'og:site_name'))->toBe('عاوز إيه')
        ->and(metaOf($page, 'og:type'))->toBe('website')
        ->and(metaOf($page, 'og:locale'))->toBe('ar_EG')
        ->and(metaOf($page, 'og:image'))->toBe($image)->toEndWith('.jpg')
        ->and(metaOf($page, 'og:image:width'))->toBe('1200')
        ->and(metaOf($page, 'og:image:height'))->toBe('630')
        ->and(metaOf($page, 'twitter:card'))->toBe('summary_large_image')
        ->and(metaOf($page, 'twitter:image'))->toBe($image)
        ->and(metaOf($page, 'robots'))->toBeNull()
        // Both photos are on the page, in their large size.
        ->and(substr_count((string) $page->getContent(), 'conversions/photo-large.webp'))->toBe(2);
});

it('makes the preview image a 1200×630 JPEG, cropped, of each photo of what can be shared', function (): void {
    $flat = rentedFlat();
    $tall = app(AddImage::class)->handle($flat, Property::PHOTOS, Images::file(Images::jpeg(900, 1600)))->refresh();
    $avatar = app(AddImage::class)->handle(User::factory()->create(), User::AVATAR, Images::file(Images::jpeg()))->refresh();

    $bytes = Storage::disk('public')->get($tall->getPathRelativeToRoot(MediaConversions::SHARE));
    [$width, $height, $type] = getimagesizefromstring((string) $bytes);

    expect([$width, $height, $type])->toBe([1200, 630, IMAGETYPE_JPEG])
        ->and($tall->hasGeneratedConversion(MediaConversions::SHARE))->toBeTrue()
        // The app waits for the two WebP sizes only; an account's picture has no share image.
        ->and(MediaConversions::ALL)->toBe(['thumb', 'large'])
        ->and($tall->isProcessed())->toBeTrue()
        ->and($avatar->hasGeneratedConversion(MediaConversions::SHARE))->toBeFalse()
        ->and($avatar->hasGeneratedConversion(MediaConversions::THUMB))->toBeTrue();
});

it('falls back to the default image while a listing has no photo', function (): void {
    $flat = rentedFlat();

    $page = $this->get("/p/{$flat->id}")->assertOk();

    expect(metaOf($page, 'og:image'))->toBe(url('/share-default.jpg'))
        ->and(getimagesize(public_path('share-default.jpg')))->toMatchArray([0 => 1200, 1 => 630, 2 => IMAGETYPE_JPEG]);
});

it('shows a craftsman: the trades, the district, the rating, and the avatar as the preview', function (): void {
    $plumbing = Trade::factory()->create(['name_ar' => 'سباك']);
    $craftsman = Provider::factory()->published()->verified()->withTrade($plumbing)->rated(18, 4)->recycle($this->city)->recycle($this->district)
        ->create(['display_name' => 'الأسطى محمود', 'bio' => 'سباكة وصيانة سخانات.', 'years_experience' => 12, 'jobs_done' => 31]);
    app(AddImage::class)->handle($craftsman, Provider::WORK, Images::file(Images::jpeg()));
    $avatar = app(AddImage::class)->handle($craftsman, Provider::AVATAR, Images::file(Images::jpeg()));

    $page = $this->get("/c/{$craftsman->id}")
        ->assertOk()
        ->assertSeeInOrder(['<h1>الأسطى محمود</h1>', 'سباك', 'الحي الثاني', '12 سنة', '4.5 من 5 (4 تقييم)', '31', 'موثّق', 'سباكة وصيانة سخانات.'], false)
        ->assertSee('<a href="https://app.awez.test/providers/'.$craftsman->id.'">افتح في عاوز إيه</a>', false);

    expect(metaOf($page, 'og:image'))->toBe($avatar->refresh()->getUrl(MediaConversions::SHARE))
        ->and(metaOf($page, 'og:description'))->toBe('سباك · الحي الثاني — سباكة وصيانة سخانات.');
});

it('shows a place: its category, address and phone, and the cover as the preview', function (): void {
    $pharmacies = PlaceCategory::factory()->create(['name_ar' => 'صيدليات']);
    $place = Place::factory()->published()->recycle($this->city)->recycle($this->district)->create([
        'place_category_id' => $pharmacies->id, 'name' => 'صيدلية الشفاء', 'description' => 'مفتوحة 24 ساعة.',
        'address_note' => 'بجوار مسجد الرحمن', 'phone' => PhoneNumber::from('01111111111'), 'delivers' => true,
    ]);
    app(AddImage::class)->handle($place, Place::LOGO, Images::file(Images::jpeg()));
    $cover = app(AddImage::class)->handle($place, Place::COVER, Images::file(Images::jpeg()));

    $page = $this->get("/s/{$place->id}")
        ->assertOk()
        ->assertSeeInOrder(['<h1>صيدلية الشفاء</h1>', 'صيدليات', 'الحي الثاني', 'بجوار مسجد الرحمن', '01111111111', 'توصيل', 'مفتوحة 24 ساعة.'], false)
        ->assertSee('<a href="https://app.awez.test/places/'.$place->id.'">افتح في عاوز إيه</a>', false);

    expect(metaOf($page, 'og:image'))->toBe($cover->refresh()->getUrl(MediaConversions::SHARE));
});

it('shows a used item: its price, condition and category', function (): void {
    $item = UsedItem::factory()->published()->recycle($this->city)->recycle($this->district)->create([
        'title' => 'غسالة أوتوماتيك 7 كيلو', 'description' => 'استعمال سنتين.', 'price' => Money::of(4500, 'EGP'),
        'negotiable' => true, 'category' => UsedItemCategory::Appliances, 'condition' => ItemCondition::Good,
    ]);

    $this->get("/u/{$item->id}")
        ->assertOk()
        ->assertSeeInOrder(['<h1>غسالة أوتوماتيك 7 كيلو</h1>', '4,500 جنيه · قابل للتفاوض', 'الحي الثاني', 'أجهزة منزلية', 'حالة كويسة', 'استعمال سنتين.'], false)
        ->assertSee('<a href="https://app.awez.test/used-items/'.$item->id.'">افتح في عاوز إيه</a>', false);
});

it('answers the friendly page, as not found, for anything that is not published', function (ContentStatus $status): void {
    $owner = User::factory()->withPhone()->create();
    $flat = rentedFlat(['user_id' => $owner->id, 'status' => $status, 'published_at' => null]);

    foreach ([null, $owner] as $viewer) {
        if ($viewer instanceof User) {
            $this->actingAs($viewer, 'sanctum');
        }

        $page = $this->get("/p/{$flat->id}")
            ->assertNotFound()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('الصفحة دي مش موجودة')
            ->assertSee('href="'.url('/properties-for-rent').'"', false)
            ->assertDontSee('شقة للإيجار 3 غرف')
            ->assertHeader('Cache-Control', 'no-cache, private');

        expect(metaOf($page, 'robots'))->toBe('noindex');
    }
})->with(array_values(array_filter(ContentStatus::cases(), fn (ContentStatus $status): bool => $status !== ContentStatus::Published)));

it('answers the friendly page for an address that names nothing', function (string $path): void {
    $this->get($path)->assertNotFound()->assertSee('الصفحة دي مش موجودة')->assertSee('افتح التطبيق');
})->with([
    'an id that is not one' => '/p/123',
    'an unknown id' => '/c/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d',
    'a property\'s id under another kind' => fn (): string => '/u/'.rentedFlat()->id,
    'an unknown kind' => '/x/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d',
    'an unknown page' => '/about-us',
]);

it('names the platform on a brokered property\'s page and nothing of its owner (invariant 2)', function (): void {
    $owner = User::factory()->withPhone('01098765432')->create(['name' => 'برعي الدمنهوري', 'email' => 'real.owner@example.com']);
    $brokered = Property::factory()->for($owner)->published()->brokered()->recycle($this->city)->recycle($this->district)
        ->create(['purpose' => PropertyPurpose::Sale, 'rent_period' => null, 'title' => 'فيلا الاختبار']);
    PropertyAgreement::factory()->for($brokered)->create(['owner_name' => 'برعي الدمنهوري', 'owner_phone' => PhoneNumber::from('01098765432')]);
    $traces = ['+201098765432', '201098765432', '01098765432', '1098765432', $owner->id, 'real.owner@example.com', 'برعي الدمنهوري'];

    $answers = [
        'the share page' => $this->get("/p/{$brokered->id}")->assertOk()->assertSee('بوساطة عاوز إيه'),
        'the share link' => $this->getJson("/api/v1/properties/{$brokered->id}/share")->assertOk(),
        'the index' => $this->get('/properties-for-sale')->assertOk()->assertSee('فيلا الاختبار'),
        'the district\'s index' => $this->get('/properties-for-sale/second-district')->assertOk()->assertSee('فيلا الاختبار'),
        'the sitemap' => $this->get('/sitemap.xml')->assertOk()->assertSee("/p/{$brokered->id}"),
    ];

    foreach ($answers as $name => $answer) {
        foreach ($traces as $trace) {
            expect(str_contains((string) $answer->getContent(), $trace))->toBeFalse("{$name} carries {$trace}");
        }
    }
});

it('never reads the owner to draw a page', function (): void {
    $flat = rentedFlat();
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $this->get("/p/{$flat->id}")->assertOk();

    expect(array_filter($queries, fn (string $sql): bool => str_contains($sql, '"users"')))->toBe([])
        ->and(count($queries))->toBeLessThanOrEqual(3);
});

it('is written in Arabic whatever the browser asks for, with no session and no cookie', function (): void {
    $flat = rentedFlat();

    $page = $this->get("/p/{$flat->id}", ['Accept-Language' => 'en-US,en;q=0.9'])->assertOk()->assertSee('افتح في عاوز إيه')->assertSee('6,500 جنيه / شهري');

    expect($page->headers->getCookies())->toBe([])
        ->and($page->headers->has('Set-Cookie'))->toBeFalse();
});

it('escapes what residents wrote', function (): void {
    $flat = rentedFlat(['title' => 'شقة <script>alert(1)</script> "حلوة"', 'description' => '<img src=x onerror=alert(1)>']);

    $page = $this->get("/p/{$flat->id}")->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<img src=x', false);

    expect(metaOf($page, 'og:title'))->toBe('شقة <script>alert(1)</script> "حلوة"');
});
