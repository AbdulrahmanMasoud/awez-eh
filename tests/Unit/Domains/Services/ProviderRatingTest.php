<?php

declare(strict_types=1);

use App\Domains\Services\Support\ProviderRating;

mutates(ProviderRating::class);

it('gives the plain average to one decimal, rounded half up, and none before the first review', function (int $sum, int $count, ?string $average): void {
    expect(ProviderRating::average($sum, $count))->toBe($average);
})->with([
    'no reviews' => [0, 0, null],
    'a negative count is no review' => [5, -1, null],
    'one five' => [5, 1, '5.0'],
    'one review of one star' => [1, 1, '1.0'],
    '4.25 rounds up' => [17, 4, '4.3'],
    '4.24 rounds down' => [106, 25, '4.2'],
    '4.6' => [23, 5, '4.6'],
    'two thirds' => [14, 3, '4.7'],
]);

it('ranks a newcomer with one five-star review under a craftsman with many good ones', function (): void {
    $rating = new ProviderRating(priorCount: 5, priorStars: 20);

    $newcomer = $rating->score(5, 1);
    $established = $rating->score(192, 40);
    $unrated = $rating->score(0, 0);

    expect((string) $newcomer)->toBe('4.1666666666666667')
        ->and((string) $established)->toBe('4.7111111111111111')
        ->and((string) $unrated)->toBe('4.0000000000000000')
        ->and($established->isGreaterThan($newcomer))->toBeTrue()
        ->and($newcomer->isGreaterThan($unrated))->toBeTrue();
});

it('rounds the score half up at 16 decimals', function (): void {
    // 2 / 3 = 0.6666...: half up writes a 7 last, truncation would write a 6.
    expect((string) new ProviderRating(priorCount: 3, priorStars: 0)->score(2, 0))->toBe('0.6666666666666667')
        // 1 / 3 = 0.3333...: rounding up would write a 4.
        ->and((string) new ProviderRating(priorCount: 3, priorStars: 0)->score(1, 0))->toBe('0.3333333333333333');
});

it('uses both numbers of the prior', function (): void {
    expect((string) new ProviderRating(1, 0)->score(4, 1))->toBe('2.0000000000000000')
        ->and((string) new ProviderRating(1, 4)->score(4, 1))->toBe('4.0000000000000000')
        ->and((string) new ProviderRating(3, 4)->score(4, 1))->toBe('2.0000000000000000');
});

it('gives the SQL of the score its two numbers in the order of its placeholders: stars, then count', function (): void {
    expect(ProviderRating::SCORE_SQL)->toBe('((rating_sum + ?)::numeric / (rating_count + ?))')
        ->and(new ProviderRating(5, 20)->scoreBindings())->toBe([20, 5])
        ->and(new ProviderRating(10, 35)->scoreBindings())->toBe([35, 10]);
});

it('refuses a prior of no review or of negative stars', function (int $count, int $stars): void {
    expect(fn (): ProviderRating => new ProviderRating($count, $stars))->toThrow(InvalidArgumentException::class);
})->with([[0, 20], [-1, 20], [5, -1]]);

it('accepts the smallest prior', function (): void {
    expect(new ProviderRating(1, 0)->priorCount)->toBe(1);
});
