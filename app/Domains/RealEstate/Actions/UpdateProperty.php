<?php

declare(strict_types=1);

namespace App\Domains\RealEstate\Actions;

use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\ArrangeCollection;
use App\Domains\Moderation\Actions\EditContent;
use App\Domains\Moderation\Support\ContentEdit;
use App\Domains\Moderation\Support\ContentEditPolicy;
use App\Domains\RealEstate\Data\PropertyChanges;
use App\Domains\RealEstate\Models\Property;
use Spatie\LaravelData\Optional;

/**
 * The owner edits their property. Changing only the price, or removing or reordering photos, keeps
 * a published property public; any other field or a new photo sends it back to review, hidden
 * until a moderator approves it (DECISIONS 108). Sold, rented and archived properties are not edited.
 */
final readonly class UpdateProperty
{
    /** The columns a change of price writes: alone, they need no review. */
    private const array KEEPS_PUBLIC = ['price', 'currency'];

    public function __construct(
        private ArrangeCollection $arrangeCollection,
        private EditContent $editContent,
    ) {}

    public function handle(Property $property, User $owner, PropertyChanges $changes): Property
    {
        $this->editContent->handle($property, $owner, new ContentEditPolicy(self::KEEPS_PUBLIC), function (Property $locked) use ($owner, $changes): ContentEdit {
            $locked->fill($changes->attributes());

            if ($locked->isDirty('district_id')) {
                $locked->forceFill(['city_id' => District::query()->whereKey($locked->district_id)->value('city_id')]);
            }

            $fields = array_keys($locked->getDirty());

            if ($changes->photos instanceof Optional) {
                return new ContentEdit($fields);
            }

            $arranged = $this->arrangeCollection->handle($locked, Property::PHOTOS, $owner, $changes->photos);

            return new ContentEdit($fields, $arranged->changed, $arranged->added);
        });

        return $property;
    }
}
