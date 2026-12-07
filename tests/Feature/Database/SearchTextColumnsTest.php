<?php

declare(strict_types=1);

use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Services\Models\Provider;
use Illuminate\Database\Eloquent\Model;

it('fills search_text with what residents search in each kind of content', function (Closure $create, string $searchText): void {
    /** @var Model $model */
    $model = $create();

    expect($model::query()->findOrFail($model->getKey())->getAttribute('search_text'))->toBe($searchText);
})->with([
    'a property: its title and description' => [
        fn (): Property => Property::factory()->create(['title' => 'شقّة للإيجار', 'description' => 'قريبة من الجامعة']),
        // Without the two-letter word (DECISIONS 39), and without the article.
        'شقه ايجار قريبه جامعه',
    ],
    'a provider: its name and bio' => [
        fn (): Provider => Provider::factory()->create(['display_name' => 'الأسطى محمود', 'bio' => 'سبّاك، خبرة ١٥ سنة']),
        // Without the comma and the two-digit number.
        'اسطي محمود سباك خبره سنه',
    ],
    'a place: its name, its description and its category\'s names' => [
        fn (): Place => Place::factory()
            ->for(PlaceCategory::factory()->state(['name_ar' => 'صيدليات', 'name_en' => 'Pharmacies']), 'category')
            ->create(['name' => 'صيدليّة الشفاء', 'description' => null]),
        'صيدليه شفاء صيدليات pharmacies',
    ],
    'a used item: its title and description' => [
        fn (): UsedItem => UsedItem::factory()->create(['title' => 'غسّالة توشيبا', 'description' => 'حالة ممتازة']),
        'غساله توشيبا حاله ممتازه',
    ],
    'a request: its body' => [
        // Hamza on yeh and alef maqsura both become yeh, as the search term will.
        fn (): ServiceRequest => ServiceRequest::factory()->create(['body' => 'محتاج كهربائى ضرورى']),
        'محتاج كهربايي ضروري',
    ],
]);
