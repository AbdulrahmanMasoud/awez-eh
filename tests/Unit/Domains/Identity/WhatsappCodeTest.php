<?php

declare(strict_types=1);

use App\Domains\Identity\Support\WhatsappCode;

it('finds the code in the message the app pre-fills and in what people really send', function (string $text, ?string $code): void {
    expect(new WhatsappCode(6)->find($text))->toBe($code);
})->with([
    'the app\'s message' => ['كود تأكيد عاوز إيه: 482913', '482913'],
    'the code alone' => ['482913', '482913'],
    'leading zeros kept' => ['كود: 004215', '004215'],
    'Arabic-Indic digits' => ['كود تأكيد عاوز إيه: ٤٨٢٩١٣', '482913'],
    'words after it' => ['482913 شكرا', '482913'],
    'on its own line' => ["أهلا\n482913\n", '482913'],
    'the first of two' => ['482913 أو 111222', '482913'],
    'five digits are not a code' => ['كود 48291', null],
    'seven digits are not a code' => ['4829137', null],
    'a phone number is not a code' => ['رقمي 01012345678', null],
    'no digits' => ['السلام عليكم', null],
    'nothing' => ['', null],
]);

it('reads the length it is given', function (): void {
    expect(new WhatsappCode(4)->find('كود 4829'))->toBe('4829')
        ->and(new WhatsappCode(4)->find('كود 482913'))->toBeNull();
});
