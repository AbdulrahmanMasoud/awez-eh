<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Enums\PropertyPurpose;
use App\Domains\RealEstate\Enums\RentPeriod;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use App\Domains\Web\Actions\BuildSitemap;
use App\Domains\Web\Jobs\RefreshSitemap;
use Brick\Money\Money;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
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
    $this->second = District::factory()->for($this->city)->create(['name_ar' => 'الحي الثاني', 'slug' => 'second-district', 'sort_order' => 1]);
    $this->seventh = District::factory()->for($this->city)->create(['name_ar' => 'الحي السابع', 'slug' => 'seventh-district', 'sort_order' => 2]);
});

function flatIn(District $district, array $state = []): Property
{
    return Property::factory()->published()->recycle(test()->city)->recycle($district)->create([
        'purpose' => PropertyPurpose::Rent, 'rent_period' => RentPeriod::Monthly, 'price' => Money::of(6500, 'EGP'), ...$state,
    ]);
}

it('lists a section\'s published listings, newest first, with their pages', function (): void {
    $old = flatIn($this->second, ['title' => 'شقة قديمة', 'published_at' => now()->subDays(3)]);
    $new = flatIn($this->seventh, ['title' => 'شقة جديدة', 'published_at' => now()->subHour()]);
    app(AddImage::class)->handle($new, Property::PHOTOS, Images::file(Images::jpeg()));
    flatIn($this->second, ['title' => 'شقة للبيع', 'purpose' => PropertyPurpose::Sale, 'rent_period' => null]);
    flatIn($this->second, ['title' => 'شقة تحت المراجعة', 'status' => ContentStatus::PendingReview, 'published_at' => null]);

    $this->get('/properties-for-rent')
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=300, public')
        ->assertSee('<title>عقارات للإيجار في مدينة السادات | عاوز إيه</title>', false)
        ->assertSee('<link rel="canonical" href="'.url('/properties-for-rent').'">', false)
        ->assertSeeInOrder(['<h1>عقارات للإيجار في مدينة السادات</h1>', 'كل المناطق', 'الحي الثاني', 'الحي السابع', 'شقة جديدة', '6,500 جنيه / شهري', 'شقة قديمة'], false)
        ->assertSee('href="'.url("/p/{$new->id}").'"', false)
        ->assertSee('href="'.url("/p/{$old->id}").'"', false)
        ->assertSee('conversions/photo-thumb.webp', false)
        ->assertSee('href="'.url('/properties-for-rent/seventh-district').'"', false)
        ->assertDontSee('شقة للبيع')
        ->assertDontSee('شقة تحت المراجعة')
        ->assertDontSee('name="robots"', false)
        ->assertDontSee('<script', false);
});

it('lists one district\'s listings on the district\'s page', function (): void {
    flatIn($this->second, ['title' => 'شقة الحي الثاني']);
    flatIn($this->seventh, ['title' => 'شقة الحي السابع']);

    $this->get('/properties-for-rent/seventh-district')
        ->assertOk()
        ->assertSee('<title>عقارات للإيجار في الحي السابع - مدينة السادات | عاوز إيه</title>', false)
        ->assertSee('<link rel="canonical" href="'.url('/properties-for-rent/seventh-district').'">', false)
        ->assertSee('شقة الحي السابع')
        ->assertDontSee('شقة الحي الثاني');
});

it('has a page for every section', function (string $section, string $title, Closure $listing): void {
    $listing = $listing();

    $this->get("/{$section}")
        ->assertOk()
        ->assertSee("<h1>{$title} في مدينة السادات</h1>", false)
        ->assertSee('href="'.url($listing).'"', false);
})->with([
    ['properties-for-sale', 'عقارات للبيع', fn (): string => '/p/'.flatIn(test()->second, ['purpose' => PropertyPurpose::Sale, 'rent_period' => null])->id],
    ['craftsmen', 'صنايعية وخدمات', fn (): string => '/c/'.Provider::factory()->published()->withTrade(Trade::factory()->create())->recycle(test()->city)->recycle(test()->second)->create()->id],
    ['places', 'محلات وأماكن', fn (): string => '/s/'.Place::factory()->published()->recycle(test()->city)->recycle(test()->second)->create()->id],
    ['used-items', 'حاجات مستعملة', fn (): string => '/u/'.UsedItem::factory()->published()->recycle(test()->city)->recycle(test()->second)->create()->id],
]);

it('turns the pages: a next and a previous link, and a canonical address per page', function (): void {
    config(['awez.web.index_page_size' => 2]);
    foreach (range(1, 5) as $n) {
        flatIn($this->second, ['title' => "شقة رقم {$n}", 'published_at' => now()->subHours($n)]);
    }

    $this->get('/properties-for-rent')
        ->assertSeeInOrder(['شقة رقم 1', 'شقة رقم 2'])->assertDontSee('شقة رقم 3')
        ->assertSee('<link rel="next" href="'.url('/properties-for-rent?page=2').'">', false)
        ->assertDontSee('rel="prev"', false);
    $this->get('/properties-for-rent?page=2')
        ->assertSeeInOrder(['شقة رقم 3', 'شقة رقم 4'])
        ->assertSee('<title>عقارات للإيجار في مدينة السادات - صفحة 2 | عاوز إيه</title>', false)
        ->assertSee('<link rel="canonical" href="'.url('/properties-for-rent?page=2').'">', false)
        ->assertSee('<link rel="prev" href="'.url('/properties-for-rent').'">', false)
        ->assertSee('<link rel="next" href="'.url('/properties-for-rent?page=3').'">', false);
    $this->get('/properties-for-rent?page=3')
        ->assertSee('شقة رقم 5')
        ->assertSee('<link rel="prev" href="'.url('/properties-for-rent?page=2').'">', false)
        ->assertDontSee('<link rel="next"', false);
});

it('keeps an empty page out of search engines and says so kindly', function (): void {
    $this->get('/used-items/second-district')
        ->assertOk()
        ->assertSee('مفيش إعلانات هنا لسه')
        ->assertSee('<meta name="robots" content="noindex">', false);
});

it('answers the friendly not-found page for what has no index', function (string $path): void {
    $this->get($path)->assertNotFound()->assertSee('الصفحة دي مش موجودة');
})->with([
    'an unknown district' => '/properties-for-rent/nowhere',
    'a district of another city' => fn (): string => '/places/'.District::factory()->create(['slug' => 'far-away'])->slug,
    'page zero' => '/places?page=0',
    'a page past the last one allowed' => '/places?page=501',
    'an unknown section' => '/cars',
]);

it('has a home page that leads to every section and to the app', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.url('/').'">', false)
        ->assertSeeInOrder(['عاوز إيه - مدينة السادات', 'عقارات للإيجار', 'عقارات للبيع', 'صنايعية وخدمات', 'محلات وأماكن', 'حاجات مستعملة'])
        ->assertSee('<a href="https://app.awez.test">افتح التطبيق</a>', false);
});

it('writes the sitemap: the home page, the indexes that list something and every published listing', function (): void {
    $flat = flatIn($this->seventh, ['updated_at' => '2026-12-01 10:00:00']);
    $draft = flatIn($this->second, ['status' => ContentStatus::Draft, 'published_at' => null]);
    $item = UsedItem::factory()->published()->recycle($this->city)->recycle($this->second)->create();

    $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $xml = simplexml_load_string((string) $response->getContent());
    $urls = [];

    foreach ($xml->url as $url) {
        $urls[(string) $url->loc] = (string) $url->lastmod;
    }

    expect($xml->getNamespaces())->toBe(['' => 'http://www.sitemaps.org/schemas/sitemap/0.9'])
        ->and(array_keys($urls))->toBe([
            url('/'),
            url('/properties-for-rent'), url('/properties-for-rent/seventh-district'),
            url('/properties-for-sale'),
            url('/craftsmen'),
            url('/places'),
            url('/used-items'), url('/used-items/second-district'),
            url("/p/{$flat->id}"),
            url("/u/{$item->id}"),
        ])
        ->and($urls[url("/p/{$flat->id}")])->toBe('2026-12-01')
        ->and($urls)->not->toHaveKey(url("/p/{$draft->id}"));
});

it('serves the sitemap from the cache until the scheduled job builds it again', function (): void {
    $this->get('/sitemap.xml')->assertOk();
    $flat = flatIn($this->second);

    $this->get('/sitemap.xml')->assertDontSee("/p/{$flat->id}");

    RefreshSitemap::dispatchSync();
    RefreshSitemap::dispatchSync();

    $this->get('/sitemap.xml')->assertSee("/p/{$flat->id}");
    expect(Cache::get(BuildSitemap::CACHE_KEY))->toBeString()
        ->and(collect(app(Schedule::class)->events())->contains(fn ($event): bool => str_contains((string) $event->description, RefreshSitemap::class) && $event->expression === '0 * * * *'))->toBeTrue();
});

it('names at most the newest listings of each kind in the sitemap', function (): void {
    config(['awez.web.sitemap_listings_per_kind' => 2]);
    $flats = collect(range(1, 3))->map(fn (int $n): Property => flatIn($this->second, ['published_at' => now()->subDays($n)]));

    $this->get('/sitemap.xml')
        ->assertSee("/p/{$flats[0]->id}")->assertSee("/p/{$flats[1]->id}")->assertDontSee("/p/{$flats[2]->id}");
});

it('tells crawlers what is theirs and where the sitemap is', function (): void {
    $response = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');

    expect($response->getContent())->toBe("User-agent: *\nDisallow: /api/\nDisallow: /admin\nDisallow: /webhooks/\nDisallow: /docs\n\nSitemap: ".url('/sitemap.xml')."\n")
        ->and(file_exists(public_path('robots.txt')))->toBeFalse();
});
