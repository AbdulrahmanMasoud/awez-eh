<?php

declare(strict_types=1);

use App\Domains\Search\Enums\SuggestionType;
use App\Domains\Search\Support\ReferenceMatcher;
use App\Domains\Search\Support\ReferenceName;
use App\Support\Text\SearchText;

/**
 * @return list<ReferenceName>
 */
function referenceNames(string ...$names): array
{
    return array_map(
        fn (string $name): ReferenceName => new ReferenceName(SuggestionType::Trade, $name, $name, $name, [], SearchText::allWords($name)),
        array_values($names),
    );
}

/**
 * @param  list<ReferenceName>  $matches
 * @return list<string>
 */
function matchedNames(array $matches): array
{
    return array_map(fn (ReferenceName $name): string => $name->nameAr, $matches);
}

it('finds a name by a whole word, by its beginning, without its article, or by a near spelling', function (string $typed, array $expected): void {
    $names = referenceNames('سباك', 'كهربائي', 'نجار', 'الحي الأول', 'الحي الثاني', 'صيدليات', 'مطاعم');

    expect(matchedNames(new ReferenceMatcher(0.25)->matching(SearchText::allWords($typed), $names, everyWord: false)))->toBe($expected);
})->with([
    'the word itself' => ['سباك', ['سباك']],
    'a longer form of it' => ['سباكه', ['سباك']],
    'its beginning, while typing' => ['كهر', ['كهربائي']],
    'two letters are enough to begin' => ['نج', ['نجار']],
    'the article alone begins every name that has it' => ['ال', ['الحي الأول', 'الحي الثاني']],
    'a plural for a singular' => ['صيدليه', ['صيدليات']],
    'another plural' => ['مطعم', ['مطاعم']],
    'without the article' => ['حي', ['الحي الأول', 'الحي الثاني']],
    'the better match first' => ['الحي الثاني', ['الحي الثاني', 'الحي الأول']],
    'any word is enough' => ['سباك شاطر', ['سباك']],
    'an unrelated word finds nothing' => ['بيتزا', []],
    'a word that only begins like a far shorter or longer one finds nothing' => ['نجاريين', []],
    'nothing typed finds nothing' => ['', []],
]);

it('asks every typed word to match when suggesting', function (): void {
    $names = referenceNames('سباك', 'الحي الأول', 'الحي الثاني');
    $matcher = new ReferenceMatcher(0.25);

    expect(matchedNames($matcher->matching(['سباك', 'شاطر'], $names, everyWord: true)))->toBe([])
        ->and(matchedNames($matcher->matching(['الحي', 'الث'], $names, everyWord: true)))->toBe(['الحي الثاني']);
});

it('keeps the given order among equal matches', function (): void {
    $names = referenceNames('الحي الثالث', 'الحي الأول', 'الحي الثاني');

    expect(matchedNames(new ReferenceMatcher(0.25)->matching(['الحي'], $names, everyWord: false)))->toBe(['الحي الثالث', 'الحي الأول', 'الحي الثاني']);
});

it('does not match under the threshold', function (): void {
    // مطعم and مطاعم are 0.375 alike.
    expect(new ReferenceMatcher(0.4)->matching(['مطعم'], referenceNames('مطاعم'), everyWord: false))->toBe([])
        ->and(new ReferenceMatcher(0.375)->matching(['مطعم'], referenceNames('مطاعم'), everyWord: false))->toHaveCount(1);
});
