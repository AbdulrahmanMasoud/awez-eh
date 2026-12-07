<?php

declare(strict_types=1);

use App\Domains\Reviews\Support\ReviewerName;
use App\Domains\Reviews\Support\ReviewText;

mutates(ReviewerName::class, ReviewText::class);

it('names a reviewer by a first name and an initial', function (string $name, string $short): void {
    expect(ReviewerName::short($name))->toBe($short);
})->with([
    ['منى إبراهيم', 'منى إ.'],
    ['منى إبراهيم السيد', 'منى إ.'],
    ['  منى   إبراهيم ', 'منى إ.'],
    ['منى', 'منى'],
    ['Mona Ibrahim', 'Mona I.'],
    ['', ''],
    ['   ', ''],
]);

it('keeps a trimmed text, and nothing of one that is only spaces', function (?string $text, ?string $kept): void {
    expect(ReviewText::clean($text))->toBe($kept);
})->with([
    ['  شغل نضيف  ', 'شغل نضيف'],
    ['شغل نضيف', 'شغل نضيف'],
    ['   ', null],
    ['', null],
    [null, null],
]);
