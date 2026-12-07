<?php

declare(strict_types=1);

use App\Support\Search\SearchTerm;

it('holds the normalized words a search compares', function (string $typed, array $words): void {
    $term = SearchTerm::from($typed);

    expect($term->words)->toBe($words)
        ->and($term->text())->toBe(implode(' ', $words))
        ->and($term->isEmpty())->toBe($words === []);
})->with([
    'spelling forms become one' => ['شقّة إيجار', ['شقه', 'ايجار']],
    'the article is taken off' => ['الشقة للإيجار بالتقسيط', ['شقه', 'ايجار', 'تقسيط']],
    'a word and its form with the article count once' => ['شقة الشقة', ['شقه']],
    'short words are left out' => ['شقة في الحي', ['شقه', 'الحي']],
    'a word typed twice counts once' => ['سباك سباك شاطر', ['سباك', 'شاطر']],
    'nothing but short words is empty' => ['في من', []],
    'spaces alone are empty' => ['   ', []],
    'punctuation alone is empty' => ['؟!،', []],
]);

it('keeps the first six words only', function (): void {
    expect(SearchTerm::from('واحد اثنان ثلاثه اربعه خمسه سته سبعه ثمانيه')->words)
        ->toBe(['واحد', 'اثنان', 'ثلاثه', 'اربعه', 'خمسه', 'سته']);
});
