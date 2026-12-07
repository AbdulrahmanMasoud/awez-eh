<?php

declare(strict_types=1);

use App\Domains\RealEstate\Enums\PropertyPurpose;
use App\Domains\Requests\Support\PurposeInBody;
use App\Support\Text\ArabicNormalizer;

it('reads whether a real-estate request wants to rent or to buy', function (string $body, ?PropertyPurpose $purpose): void {
    expect(PurposeInBody::find(new ArabicNormalizer()->normalize($body)))->toBe($purpose);
})->with([
    'rent' => ['عايز شقة إيجار ٢ غرف قريبة من الجامعة', PropertyPurpose::Rent],
    'for rent' => ['مطلوب محل صغير للإيجار على شارع رئيسي', PropertyPurpose::Rent],
    'to rent, as a verb' => ['عايز أأجر شقة مفروشة', PropertyPurpose::Rent],
    'buy' => ['عايز أشتري أرض ٣٠٠ متر في السكنية التامنة', PropertyPurpose::Sale],
    'for sale' => ['مطلوب شقة للبيع بالتقسيط', PropertyPurpose::Sale],
    'ownership' => ['شقة تمليك ٣ غرف', PropertyPurpose::Sale],
    'in English' => ['Looking to rent a flat', PropertyPurpose::Rent],
    'a word that only holds a stem' => ['محتاج شقة في حي الربيع', null],
    'neither' => ['محتاج شقة ٣ غرف قريبة من المدارس', null],
    'both' => ['شقة إيجار أو تمليك حسب السعر', null],
]);
