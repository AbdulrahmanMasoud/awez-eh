<?php

declare(strict_types=1);

use App\Domains\Requests\Enums\ContactDetail;
use App\Domains\Requests\Support\ContactFilter;

it('finds a phone number however it is written', function (string $text): void {
    expect(ContactFilter::find($text))->toBe(ContactDetail::Phone);
})->with([
    'a mobile' => ['محتاج سباك ضروري كلمني 01012345678'],
    'spaced' => ['كلمني على 010 1234 5678 بعد المغرب'],
    'dashed' => ['رقمي 010-1234-5678'],
    'dotted' => ['رقمي 010.1234.5678'],
    'one digit at a time' => ['0 1 0 1 2 3 4 5 6 7 8'],
    'Eastern Arabic digits' => ['كلمني ٠١٠١٢٣٤٥٦٧٨'],
    'Eastern Arabic digits, spaced' => ['كلمني ٠١٠ ١٢٣٤ ٥٦٧٨'],
    'Persian digits' => ['کلمني ۰۱۰۱۲۳۴۵۶۷۸'],
    'mixed digits' => ['رقمي 010١٢٣٤5678'],
    'with the country code' => ['واتساب +20 10 1234 5678'],
    'with 0020' => ['0020 1012345678'],
    'without the leading zero' => ['الرقم 1012345678'],
    'in parentheses' => ['(010) 1234 5678'],
    'a landline with its area code' => ['تليفون المحل 048 2601234'],
    'joined by a tatweel' => ['010ـ1234ـ5678'],
    'glued to a word' => ['سباك01012345678ضروري'],
]);

it('finds a link or an email address', function (string $text): void {
    expect(ContactFilter::find($text))->toBe(ContactDetail::Link);
})->with([
    'http' => ['شوف الصور http://example.com/a'],
    'https' => ['https://facebook.com/someone'],
    'www' => ['ادخل على www.example.org'],
    'a bare domain' => ['صفحتي example.com'],
    'wa.me' => ['كلمني wa.me/someone'],
    't.me' => ['قناتي t.me/sabak'],
    'in capitals' => ['FACEBOOK.COM/sabak'],
    'an Egyptian domain' => ['محلنا sabak.com.eg'],
    'an email' => ['ابعتلي على sabak@example.com'],
]);

it('lets ordinary text through, numbers included', function (string $text): void {
    expect(ContactFilter::find($text))->toBeNull();
})->with([
    'plain' => ['محتاج سباك ضروري النهاردة، فيه تسريب في الحمام.'],
    'a budget' => ['عايز شقة إيجار ٢ غرف قريبة من الجامعة، الميزانية لحد ٤ آلاف.'],
    'a large price' => ['عايز أشتري شقة في حدود 2500000 جنيه'],
    'a price range' => ['الميزانية من 5000 - 8000 جنيه'],
    'an area and rooms' => ['شقة 120 متر 3 غرف 2 حمام الدور 4'],
    'a date and a time' => ['محتاج نقل عفش يوم 25/12/2026 الساعة 10:30'],
    'a sentence without a space after its stop' => ['محتاج سباك.ضروري جدا'],
    'English words with a stop' => ['Need a plumber.Thanks'],
    'a model number' => ['لابتوب Dell 5520 رام 16 و 512 SSD'],
    'empty' => [''],
]);

it('names the phone number first when a text holds both', function (): void {
    expect(ContactFilter::find('01012345678 أو example.com'))->toBe(ContactDetail::Phone);
});
