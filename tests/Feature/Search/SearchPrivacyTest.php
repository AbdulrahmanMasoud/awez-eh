<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\RealEstate\Enums\PropertyPurpose;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Models\PropertyAgreement;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use App\Support\Geo\Point;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->city = City::factory()->create();
    $this->district = District::factory()->for($this->city)->create();
    $this->trade = Trade::factory()->create(['name_ar' => 'سباك', 'name_en' => 'Plumber']);
    $this->category = PlaceCategory::factory()->create(['name_ar' => 'مطاعم', 'name_en' => 'Restaurants']);
});

/**
 * Every search endpoint, asked for the word every row of these tests holds, in every order.
 *
 * @return array<string, TestResponse>
 */
function everySearchAnswer(string $word = 'الاختبار'): array
{
    $near = ['lat' => 30.3705, 'lng' => 30.5085, 'radius_m' => 20000];
    $answers = [];

    $queries = [
        'properties' => [[], ['sort' => 'relevance'], ['sort' => 'newest'], ['sort' => 'price_asc'], ['sort' => 'price_desc'], ['sort' => 'nearest', ...$near], ['brokered' => 'true']],
        'providers' => [[], ['sort' => 'relevance'], ['sort' => 'rating'], ['sort' => 'jobs_done'], ['sort' => 'newest'], ['sort' => 'nearest', 'lat' => 30.3705, 'lng' => 30.5085]],
        'places' => [[], ['sort' => 'relevance'], ['sort' => 'newest'], ['sort' => 'name'], ['sort' => 'nearest', ...$near]],
        'used-items' => [[], ['sort' => 'relevance'], ['sort' => 'newest'], ['sort' => 'price_asc'], ['sort' => 'price_desc'], ['sort' => 'nearest', ...$near]],
    ];

    foreach ($queries as $list => $variants) {
        foreach ($variants as $variant) {
            $answers["{$list} ".json_encode($variant)] = test()->getJson("/api/v1/{$list}?".http_build_query(['q' => $word, ...$variant]))->assertOk();
        }
    }

    $answers['search'] = test()->getJson('/api/v1/search?'.http_build_query(['q' => $word]))->assertOk();
    $answers['suggest'] = test()->getJson('/api/v1/search/suggest?'.http_build_query(['q' => $word]))->assertOk();
    $answers['suggest, first letters'] = test()->getJson('/api/v1/search/suggest?'.http_build_query(['q' => mb_substr($word, 0, 4)]))->assertOk();

    return $answers;
}

it('never carries an owner\'s number in any form, account id or email in any search answer', function (): void {
    $centre = new Point(30.3705, 30.5085);
    $owner = User::factory()->withPhone('01098765432')->create(['name' => 'صاحب الإعلان', 'email' => 'search.owner@example.com']);
    $phone = PhoneNumber::from('01098765432');

    $property = Property::factory()->for($owner)->published()->recycle($this->city)->recycle($this->district)->create(['title' => 'شقة الاختبار', 'location' => $centre]);
    $provider = Provider::factory()->for($owner)->published()->recycle($this->city)->recycle($this->district)->withTrade($this->trade)->create(['display_name' => 'أسطى الاختبار', 'location' => $centre]);
    $place = Place::factory()->for($owner)->published()->recycle($this->city)->recycle($this->district)->for($this->category, 'category')
        ->create(['name' => 'مطعم الاختبار', 'location' => $centre, 'phone' => PhoneNumber::fromMobileOrLandline('0482601234'), 'whatsapp' => PhoneNumber::from('01111111111')]);
    $item = UsedItem::factory()->for($owner)->published()->recycle($this->city)->recycle($this->district)->create(['title' => 'كرسي الاختبار', 'location' => $centre]);

    // The place and the craftsman are suggested by their names: those lines carry nothing either.

    $traces = [
        'the number as stored' => $phone->e164(),
        'without the plus' => ltrim($phone->e164(), '+'),
        'as dialled in Egypt' => $phone->national(),
        'without the leading zero' => '1098765432',
        'with spaces' => '010 9876 5432',
        'the email' => 'search.owner@example.com',
    ];

    $answers = everySearchAnswer();

    // Each kind is really in the answers that should hold it.
    expect($answers['properties []']->json('data.*.id'))->toBe([$property->id])
        ->and($answers['providers []']->json('data.*.id'))->toBe([$provider->id])
        ->and($answers['places []']->json('data.*.id'))->toBe([$place->id])
        ->and($answers['used-items []']->json('data.*.id'))->toBe([$item->id])
        ->and($answers['search']->json('data.properties.items.0.id'))->toBe($property->id)
        ->and($answers['search']->json('data.providers.items.0.id'))->toBe($provider->id)
        ->and($answers['search']->json('data.places.items.0.id'))->toBe($place->id)
        ->and($answers['search']->json('data.used_items.items.0.id'))->toBe($item->id)
        ->and($answers['suggest']->json('data.*.text'))->toBe(['مطعم الاختبار', 'أسطى الاختبار']);

    // The same again for a signed-in resident who owns none of it.
    Sanctum::actingAs(User::factory()->withPhone()->create());

    foreach (everySearchAnswer() as $name => $answer) {
        $answers["{$name}, signed in"] = $answer;
    }

    foreach ($answers as $name => $answer) {
        $body = (string) $answer->getContent();
        $digits = (string) preg_replace('/[^0-9+]/', '', $body);

        foreach ($traces as $what => $trace) {
            expect(str_contains($body, $trace))->toBeFalse("{$name} carries {$what}");
        }

        // Whatever separates the digits.
        expect(str_contains($digits, '1098765432'))->toBeFalse("{$name} carries the number's digits");
    }

    // A place's own public numbers are the business's, and are shown (DECISIONS 128): the test
    // above would be vacuous if no number at all could appear.
    expect((string) $answers['places []']->getContent())->toContain('+201111111111');
});

it('never leads to a brokered property\'s owner through search', function (): void {
    $owner = User::factory()->withPhone('01098765432')->create(['name' => 'برعي الدمنهوري', 'email' => 'real.owner@example.com']);
    $brokered = Property::factory()->for($owner)->published()->brokered()->recycle($this->city)->recycle($this->district)
        ->state(['purpose' => PropertyPurpose::Sale, 'rent_period' => null])
        ->create(['title' => 'فيلا الاختبار', 'location' => new Point(30.3705, 30.5085)]);
    PropertyAgreement::factory()->for($brokered)->create(['owner_name' => 'برعي الدمنهوري', 'owner_phone' => PhoneNumber::from('01098765432')]);
    $traces = ['+201098765432', '201098765432', '01098765432', '1098765432', $owner->id, 'real.owner@example.com', 'برعي الدمنهوري'];

    $answers = everySearchAnswer();
    Sanctum::actingAs(User::factory()->withPhone()->create());
    $answers = [...$answers, ...collect(everySearchAnswer())->mapWithKeys(fn (TestResponse $answer, string $name): array => ["{$name}, signed in" => $answer])->all()];

    // The public pages and the share link (step 4.0) say no more than search does.
    $this->withoutVite();
    $answers = [
        ...$answers,
        'the share page' => $this->get("/p/{$brokered->id}")->assertOk()->assertSee('فيلا الاختبار'),
        'the share link' => $this->getJson("/api/v1/properties/{$brokered->id}/share")->assertOk(),
        'the index page' => $this->get('/properties-for-sale')->assertOk()->assertSee('فيلا الاختبار'),
        'the sitemap' => $this->get('/sitemap.xml')->assertOk()->assertSee($brokered->id),
    ];

    expect($answers['properties []']->json('data.0.id'))->toBe($brokered->id)
        ->and($answers['properties {"brokered":"true"}']->json('data.0.id'))->toBe($brokered->id)
        ->and($answers['search']->json('data.properties.items.0.advertiser'))->toBe([
            'is_platform' => true,
            'name' => 'عاوز إيه',
            'avatar_url' => null,
            'member_since' => null,
            'has_confirmed_phone' => true,
        ]);

    foreach ($answers as $name => $answer) {
        foreach ($traces as $trace) {
            expect(str_contains((string) $answer->getContent(), $trace))->toBeFalse("{$name} carries {$trace}");
        }
    }

    // The owner's name is not searchable either: it is in no search text.
    expect($this->getJson('/api/v1/search?'.http_build_query(['q' => 'برعي الدمنهوري']))->assertOk()->json('data.properties.total'))->toBe(0);
});

it('never finds a row that is not published, through any search endpoint, even for its owner', function (ContentStatus $status): void {
    $owner = User::factory()->withPhone()->create();
    $rows = [
        Property::factory()->for($owner)->inStatus($status)->recycle($this->city)->recycle($this->district)->create(['title' => 'شقة الاختبار المخفية']),
        Provider::factory()->for($owner)->inStatus($status)->recycle($this->city)->recycle($this->district)->withTrade($this->trade)->create(['display_name' => 'أسطى الاختبار المخفي']),
        Place::factory()->for($owner)->inStatus($status)->recycle($this->city)->recycle($this->district)->create(['name' => 'مطعم الاختبار المخفي']),
        UsedItem::factory()->for($owner)->inStatus($status)->recycle($this->city)->recycle($this->district)->create(['title' => 'كرسي الاختبار المخفي']),
    ];

    $check = function () use ($rows): void {
        foreach (everySearchAnswer() as $name => $answer) {
            $body = (string) $answer->getContent();

            foreach ($rows as $row) {
                expect(str_contains($body, $row->id))->toBeFalse("{$name} carries an unpublished row");
            }

            expect(str_contains($body, 'المخفي'))->toBeFalse("{$name} carries an unpublished row's words");
        }

        // The trade's name too finds no unpublished craftsman.
        expect($this->getJson('/api/v1/search?'.http_build_query(['q' => 'سباك']))->assertOk()->json('data.providers'))->toBe(['total' => 0, 'items' => []])
            ->and($this->getJson('/api/v1/providers?'.http_build_query(['q' => 'سباك']))->assertOk()->json('data'))->toBe([]);
    };

    $check();

    // Search is the public's: the owner finds their unpublished rows in their own lists, not here.
    Sanctum::actingAs($owner);
    $check();
})->with([ContentStatus::Draft, ContentStatus::PendingReview, ContentStatus::Paused, ContentStatus::Rejected, ContentStatus::Archived]);

it('stops finding a row the moment it leaves the public, and finds it again when it is back', function (): void {
    $item = UsedItem::factory()->published()->create(['title' => 'كرسي الاختبار']);
    $found = fn (): array => $this->getJson('/api/v1/used-items?'.http_build_query(['q' => 'كرسي']))->assertOk()->json('data.*.id');

    expect($found())->toBe([$item->id]);

    $item->forceFill(['status' => ContentStatus::Sold])->save();
    expect($found())->toBe([])
        ->and($this->getJson('/api/v1/search?'.http_build_query(['q' => 'كرسي']))->json('data.used_items.total'))->toBe(0);

    $item->forceFill(['status' => ContentStatus::Published])->save();
    expect($found())->toBe([$item->id]);
});
