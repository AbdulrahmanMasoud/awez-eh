<?php

declare(strict_types=1);

use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Media\Models\Media;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceClaim;
use App\Domains\RealEstate\Models\Property;
use Database\Seeders\DemoPhotosSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
});

it('gives each demo property three drawn photos through the real path, once', function (): void {
    $properties = Property::factory()->count(2)->published()->create();

    $this->seed(DemoPhotosSeeder::class);
    $this->seed(DemoPhotosSeeder::class);

    foreach ($properties as $property) {
        $photos = $property->refresh()->getMedia(Property::PHOTOS);

        expect($photos)->toHaveCount(DemoPhotosSeeder::PHOTOS_PER_PROPERTY)
            ->and($photos->every(fn (Media $media): bool => $media->isProcessed() && $media->file_name === 'photo.jpg' && $media->width === 1600))->toBeTrue();
    }
});

it('refuses to draw demo photos outside local and testing', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => app(DemoPhotosSeeder::class)->run(app(AddImage::class)))->toThrow(LogicException::class);

    app()->detectEnvironment(fn (): string => 'testing');
});

it('gives each demo place a logo, a cover and photos, and each waiting claim its private proof, once', function (): void {
    $place = Place::factory()->unclaimed()->published()->create();
    $claim = PlaceClaim::factory()->for($place)->create();

    $this->seed(DemoPhotosSeeder::class);
    $this->seed(DemoPhotosSeeder::class);

    $place->refresh();
    $proof = $claim->refresh()->getMedia(PlaceClaim::PROOF);

    expect($place->getMedia(Place::LOGO))->toHaveCount(1)
        ->and($place->getMedia(Place::COVER))->toHaveCount(1)
        ->and($place->getMedia(Place::PHOTOS))->toHaveCount(DemoPhotosSeeder::PHOTOS_PER_PLACE)
        ->and($place->getMedia(Place::PHOTOS)->every(fn (Media $media): bool => $media->isProcessed() && $media->width === 1600))->toBeTrue()
        ->and($proof)->toHaveCount(1)
        ->and($proof->first()?->isPrivate())->toBeTrue()
        ->and($proof->first()?->generated_conversions)->toBe([]);
});

it('gives each demo used item two drawn photos through the real path, once, whatever its category', function (): void {
    $items = collect(UsedItemCategory::cases())->map(fn (UsedItemCategory $category): UsedItem => UsedItem::factory()->published()->create(['category' => $category]));

    $this->seed(DemoPhotosSeeder::class);
    $this->seed(DemoPhotosSeeder::class);

    foreach ($items as $item) {
        $photos = $item->refresh()->getMedia(UsedItem::PHOTOS);

        expect($photos)->toHaveCount(DemoPhotosSeeder::PHOTOS_PER_USED_ITEM)
            ->and($photos->every(fn (Media $media): bool => $media->isProcessed() && $media->width === 1600))->toBeTrue();
    }
});
