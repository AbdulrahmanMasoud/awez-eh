<?php

declare(strict_types=1);

use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceItem;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Search\Actions\RefillSearchText;
use App\Support\Search\SearchVocabulary;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

/**
 * @return list<string>
 */
function knownWords(): array
{
    return DB::table('search_words')->orderBy('word')->pluck('word')->all();
}

/**
 * The known words each typed word stands for, at the app's threshold.
 *
 * @param  list<string>  $typed
 * @return array<string, array<string, float>>
 */
function wordForms(array $typed, int $limit = 10): array
{
    return DB::transaction(function () use ($typed, $limit): array {
        DB::select('select set_config(?, ?, true)', [SearchVocabulary::THRESHOLD_SETTING, (string) config('awez.search.similarity_threshold')]);

        return array_map(
            fn (array $forms): array => array_map(fn (float $similarity): float => round($similarity, 2), $forms),
            new SearchVocabulary()->forms($typed, $limit),
        );
    });
}

it('learns the words of every search text written, once each', function (): void {
    $property = Property::factory()->published()->create(['title' => 'شقة للإيجار', 'description' => 'شقة بحري']);
    expect(knownWords())->toBe(['ايجار', 'بحري', 'شقه']);

    // An edit adds its new words; a save that leaves the text alone writes nothing.
    $property->update(['title' => 'شقة للبيع']);
    expect(knownWords())->toBe(['ايجار', 'بحري', 'بيع', 'شقه']);

    DB::enableQueryLog();
    $property->update(['bedrooms' => 4]);
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'search_words'))->all())->toBe([]);
    DB::disableQueryLog();

    // What follows a relation is learned too.
    $place = Place::factory()->published()->create(['name' => 'فطاطري', 'description' => null]);
    PlaceItem::factory()->for($place)->create(['name' => 'بيتزا']);
    expect(knownWords())->toContain('فطاطري', 'بيتزا');
});

it('gives each typed word the known words like it, the nearest first', function (): void {
    new SearchVocabulary()->remember('شقه شقق ايجار سباك سباكه نجار بيع بيت بيض موبايل موبايلات null');

    expect(wordForms(['شقه', 'ايجرا', 'سباك', 'مطعم']))->toBe([
        'ايجرا' => ['ايجار' => 0.33],
        'سباك' => ['سباك' => 1.0, 'سباكه' => 0.57],
        'شقه' => ['شقه' => 1.0, 'شقق' => 0.33],
    ])
        ->and(wordForms(['سباك'], 1))->toBe(['سباك' => ['سباك' => 1.0]])
        // A word spelled like a keyword of PostgreSQL's array syntax is a word like any other.
        ->and(wordForms(['null']))->toBe(['null' => ['null' => 1.0]])
        ->and(wordForms(['مطعم']))->toBe([])
        // Words two letters apart or more must be half alike: pizza is not a house, nor a sale.
        ->and(wordForms(['بيتزا']))->toBe([])
        ->and(wordForms(['بيع']))->toBe(['بيع' => ['بيع' => 1.0, 'بيت' => 0.33, 'بيض' => 0.33]])
        ->and(wordForms(['موبايلات']))->toBe(['موبايلات' => ['موبايلات' => 1.0, 'موبايل' => 0.6]]);
});

it('measures two words as the row-by-row comparison of step 1.2 did', function (): void {
    new SearchVocabulary()->remember('صيدليه');

    // strict_word_similarity of a word with a one-word text is the similarity of the two words.
    $strict = DB::selectOne("select strict_word_similarity('صيدله', 'صيدليه') as value")->value;

    expect(wordForms(['صيدله']))->toBe(['صيدله' => ['صيدليه' => round((float) $strict, 2)]]);
});

it('writes the same words from two sides without waiting in a circle: they are sorted', function (): void {
    expect(SearchVocabulary::words('نجار سباك', 'سباك حداد'))->toBe(['حداد', 'سباك', 'نجار'])
        ->and(SearchVocabulary::words('', '  '))->toBe([])
        ->and(SearchVocabulary::array(['سباك', 'null', 'a"b']))->toBe('{"سباك","null","a\\"b"}');

    new SearchVocabulary()->remember('');
    expect(knownWords())->toBe([]);
});

it('forgets, at the refill, the words no row holds any more, and keeps a word met meanwhile', function (): void {
    Date::setTestNow('2026-12-01 10:00:00');
    $kept = UsedItem::factory()->published()->create(['title' => 'غسالة توشيبا', 'description' => 'ممتازة']);
    $gone = UsedItem::factory()->published()->create(['title' => 'ثلاجة شارب', 'description' => 'ممتازة']);
    $gone->delete();
    DB::table('search_words')->update(['created_at' => '2026-12-01 10:00:00']);

    expect(knownWords())->toContain('ثلاجه', 'شارب');

    Date::setTestNow('2026-12-07 04:15:00');
    // A row saved while the refill reads the tables: its word is newer than the refill's start.
    DB::table('search_words')->insert(['word' => 'جديده', 'created_at' => '2026-12-07 04:15:02']);

    app(RefillSearchText::class)->handle();

    expect(knownWords())->toBe(['توشيبا', 'جديده', 'غساله', 'ممتازه'])
        ->and(UsedItem::search('غساله')->keys()->all())->toBe([$kept->id]);
});

it('learns again, at the refill, the words of rows written while the table of words was empty', function (): void {
    $item = UsedItem::factory()->published()->create(['title' => 'غسالة توشيبا', 'description' => 'ممتازة']);
    DB::table('search_words')->delete();

    expect(UsedItem::search('غساله')->keys()->all())->toBe([]);

    app(RefillSearchText::class)->handle();

    expect(UsedItem::search('غساله')->keys()->all())->toBe([$item->id]);
});

it('refills the words every week', function (): void {
    $event = collect(Schedule::events())->first(fn ($event): bool => str_contains((string) $event->command, 'awez:refill-search-text'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('15 4 * * 0');
});
