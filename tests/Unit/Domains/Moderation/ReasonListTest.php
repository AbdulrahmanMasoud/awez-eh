<?php

declare(strict_types=1);

use App\Domains\Moderation\Contracts\ListedReason;
use App\Domains\Moderation\Support\ReasonList;

enum FirstReasons: string implements ListedReason
{
    case Blurry = 'blurry';
    case Other = 'other';

    public function label(?string $locale = null): string
    {
        return ($locale ?? 'default').':'.$this->value;
    }
}

enum MoreReasons: string implements ListedReason
{
    case Prohibited = 'prohibited';
    case NotAnItem = 'not_an_item';

    public function label(?string $locale = null): string
    {
        return ($locale ?? 'default').':'.$this->value;
    }
}

it('lists the reasons in order, keyed by their values', function (): void {
    expect(new ReasonList(FirstReasons::cases())->options())->toBe(['blurry' => 'default:blurry', 'other' => 'default:other'])
        ->and(new ReasonList([])->options())->toBe([]);
});

it('adds a kind\'s own reasons after the listed ones and keeps "other" last', function (): void {
    $list = new ReasonList(FirstReasons::cases())->with(...MoreReasons::cases());

    expect(array_keys($list->options()))->toBe(['blurry', 'prohibited', 'not_an_item', 'other'])
        ->and(array_keys(new ReasonList(FirstReasons::cases())->with()->options()))->toBe(['blurry', 'other'])
        ->and(array_keys(new ReasonList([FirstReasons::Blurry])->with(MoreReasons::Prohibited)->options()))->toBe(['blurry', 'prohibited']);
});

it('leaves the list it was built from as it was', function (): void {
    $list = new ReasonList(FirstReasons::cases());
    $list->with(...MoreReasons::cases());

    expect(array_keys($list->options()))->toBe(['blurry', 'other']);
});

it('writes the listed reason in the reader\'s language, then the moderator\'s words', function (): void {
    $list = new ReasonList(FirstReasons::cases())->with(...MoreReasons::cases());

    expect($list->compose('blurry', null, 'ar'))->toBe('ar:blurry')
        ->and($list->compose('prohibited', '  a rifle  ', 'en'))->toBe('en:prohibited a rifle')
        ->and($list->compose('blurry', '   ', 'ar'))->toBe('ar:blurry');
});

it('sends only the moderator\'s words for "other", an unknown reason or none', function (): void {
    $list = new ReasonList(FirstReasons::cases());

    expect($list->compose('other', 'my words', 'ar'))->toBe('my words')
        ->and($list->compose('prohibited', 'my words', 'ar'))->toBe('my words')
        ->and($list->compose(null, 'my words', 'ar'))->toBe('my words')
        ->and($list->compose('other', null, 'ar'))->toBe('')
        ->and($list->compose(null, null, 'ar'))->toBe('');
});
