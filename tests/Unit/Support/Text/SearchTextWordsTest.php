<?php

declare(strict_types=1);

use App\Support\Text\SearchText;

it('keeps the normalized words of three letters and up, in order', function (string $text, string $searchText): void {
    expect(implode(' ', SearchText::words($text)))->toBe($searchText);
})->with([
    'short words are left out' => ['شقة في الحي الثاني من المالك', 'شقه الحي الثاني المالك'],
    'a word of exactly three letters stays' => ['بيت على شارع', 'بيت علي شارع'],
    'a word of two letters goes, whatever it is' => ['تي في 42 بوصة', 'بوصه'],
    'numbers follow the same rule' => ['شقة 3 غرف 140 متر', 'شقه غرف 140 متر'],
    'eastern digits are read as digits' => ['مساحة ١٤٠ متر', 'مساحه 140 متر'],
    'punctuation separates words and is not kept' => ['سبّاك، خبرة (15 سنة)؛ ممتاز!', 'سباك خبره سنه ممتاز'],
    'marks inside a word do not split it' => ['صيدليّة غسّالة مـحـمـد', 'صيدليه غساله محمد'],
    'a slash or a dash between words separates them' => ['بيع/إيجار شقة-دوبلكس', 'بيع ايجار شقه دوبلكس'],
    'latin text is lowercased' => ['iPhone 12 Pro MAX', 'iphone pro max'],
    'nothing but short words leaves nothing' => ['في من لا', ''],
    'empty stays empty' => ['', ''],
]);

it('joins several texts as one', function (): void {
    expect(SearchText::of('مطعم كشري', '', 'فول وطعمية'))->toBe('مطعم كشري فول وطعميه')
        ->and(SearchText::words('مطعم الشبراوي', 'كشري'))->toBe(['مطعم', 'الشبراوي', 'كشري']);
});

it('stores each word once, bare: without the article written onto it', function (string $text, string $searchText): void {
    expect(SearchText::of($text))->toBe($searchText);
})->with([
    'the article' => ['الشقة واسعة', 'شقه واسعه'],
    'the article after ل' => ['شقة للإيجار', 'شقه ايجار'],
    'the article after و, ب, ف and ك' => ['والمطبخ بالتقسيط فالسعر كالجديد', 'مطبخ تقسيط سعر جديد'],
    'not when under three letters would be left' => ['الحي للبي', 'الحي للبي'],
    'a word without it stays as it is' => ['شقة بحري', 'شقه بحري'],
    'a word said twice is kept once, where it first comes' => ['شقة واسعة جدا شقة بحري واسعة', 'شقه واسعه جدا بحري'],
    'so is a word said with and without the article' => ['إيجار شقة للإيجار الشقة', 'ايجار شقه'],
    'numbers are words like any other' => ['140 متر 140', '140 متر'],
    'a lone and written onto a word is left: many words begin with that letter' => ['كهرباء وسباكة ورشة واسعة', 'كهرباء وسباكه ورشه واسعه'],
]);

it('takes the article off a word, when a word is left', function (string $word, string $bare): void {
    expect(SearchText::bare($word))->toBe($bare);
})->with([
    ['الشقه', 'شقه'], ['للايجار', 'ايجار'], ['بالتقسيط', 'تقسيط'], ['والمطبخ', 'مطبخ'],
    ['الحي', 'الحي'], ['شقه', 'شقه'], ['لل', 'لل'], ['', ''],
]);

it('keeps short words too when asked for every word, for text still being typed', function (): void {
    expect(SearchText::allWords('سب'))->toBe(['سب'])
        ->and(SearchText::allWords('شقة في الحي'))->toBe(['شقه', 'في', 'الحي'])
        ->and(SearchText::allWords('  ،  '))->toBe([]);
});

it('gives the same words for a text and for the words it made', function (string $text): void {
    expect(SearchText::words(implode(' ', SearchText::words($text))))->toBe(SearchText::words($text));
})->with(['شقّة للإيجار، في الحي الثاني!', 'الأسطى محمود: سبّاك (خبرة ١٥ سنة)', 'iPhone 12 — حالة ممتازة']);
