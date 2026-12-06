<?php

declare(strict_types=1);

use App\Support\Text\TrigramSimilarity;

it('measures two words as pg_trgm does', function (string $first, string $second, float $similarity): void {
    expect(round(TrigramSimilarity::between($first, $second), 3))->toBe($similarity)
        ->and(TrigramSimilarity::between($second, $first))->toBe(TrigramSimilarity::between($first, $second));
})->with([
    'the same word' => ['سباك', 'سباك', 1.0],
    // pg_trgm: select similarity('سباك', 'سباكه') = 0.5714286
    'a letter more' => ['سباك', 'سباكه', 0.571],
    // select similarity('مطعم', 'مطاعم') = 0.375
    'a singular and its plural' => ['مطعم', 'مطاعم', 0.375],
    // select similarity('صيدليه', 'صيدليات') = 0.5
    'another plural' => ['صيدليه', 'صيدليات', 0.5],
    'nothing in common' => ['سباك', 'مطعم', 0.0],
    'an empty word' => ['', 'مطعم', 0.0],
]);
