<?php

declare(strict_types=1);

use App\Domains\Services\Enums\ProviderBadge;
use App\Domains\Services\Support\BadgeRules;

mutates(BadgeRules::class);

beforeEach(function (): void {
    // Under 30 minutes over at least 5 answers; 20 jobs; 4.5 over at least 10 reviews.
    $this->rules = new BadgeRules(30, 5, 20, 45, 10);
});

it('finds twice the median of a list, whatever its order', function (array $numbers, ?int $doubled): void {
    expect(BadgeRules::medianDoubled($numbers))->toBe($doubled);
})->with([
    'nothing' => [[], null],
    'one number' => [[7], 14],
    'two numbers: their sum' => [[10, 4], 14],
    'three, unsorted' => [[9, 1, 5], 10],
    'four, unsorted: the two in the middle' => [[100, 1, 3, 8], 11],
    'five' => [[5, 4, 3, 2, 1], 6],
]);

it('gives "quick reply" for a median under the limit, once enough bookings were answered', function (array $waits, bool $earned): void {
    expect($this->rules->repliesFast($waits))->toBe($earned);
})->with([
    'no answers' => [[], false],
    'four fast answers: not enough yet' => [[60, 60, 60, 60], false],
    'five fast answers' => [[60, 60, 60, 60, 60], true],
    'a median one second under 30 minutes' => [[1799, 1799, 1799, 5000, 5000], true],
    'a median of 30 minutes exactly' => [[1800, 1800, 1800, 10, 10], false],
    'an even count whose median is half a second under' => [[1799, 1800, 10, 10, 9000, 9000], true],
    'an even count whose median is the limit' => [[1800, 1800, 10, 10, 9000, 9000], false],
    'mostly slow, two instant' => [[0, 0, 7200, 7200, 7200], false],
]);

it('gives "many jobs" from the threshold up', function (int $jobs, bool $earned): void {
    expect($this->rules->hasManyJobs($jobs))->toBe($earned);
})->with([[19, false], [20, true], [21, true], [0, false]]);

it('gives "top rated" for an average at the threshold or above, over enough reviews', function (int $sum, int $count, bool $earned): void {
    expect($this->rules->isTopRated($sum, $count))->toBe($earned);
})->with([
    'no reviews' => [0, 0, false],
    'nine perfect reviews: not enough' => [45, 9, false],
    'ten reviews at 4.5 exactly' => [45, 10, true],
    'ten reviews at 4.4' => [44, 10, false],
    'ten reviews at 4.6' => [46, 10, true],
    'eleven reviews at 4.45' => [49, 11, false],
    'twenty at 4.5' => [90, 20, true],
]);

it('names no review as top rated even when no review is needed', function (): void {
    expect(new BadgeRules(30, 5, 20, 0, 0)->isTopRated(0, 0))->toBeFalse()
        ->and(new BadgeRules(30, 5, 20, 45, 1)->isTopRated(5, 1))->toBeTrue();
});

it('lists what was earned, in a fixed order', function (): void {
    $fast = [60, 60, 60, 60, 60];

    expect($this->rules->earned($fast, 20, 45, 10))->toBe([ProviderBadge::QuickReply, ProviderBadge::ManyJobs, ProviderBadge::TopRated])
        ->and($this->rules->earned([], 20, 0, 0))->toBe([ProviderBadge::ManyJobs])
        ->and($this->rules->earned($fast, 0, 0, 0))->toBe([ProviderBadge::QuickReply])
        ->and($this->rules->earned([], 0, 50, 10))->toBe([ProviderBadge::TopRated])
        ->and($this->rules->earned([], 0, 0, 0))->toBe([]);
});
