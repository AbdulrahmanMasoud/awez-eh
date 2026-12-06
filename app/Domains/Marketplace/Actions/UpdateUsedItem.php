<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Data\UsedItemChanges;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Media\Actions\ArrangeCollection;
use App\Domains\Moderation\Actions\EditContent;
use App\Domains\Moderation\Support\ContentEdit;
use App\Domains\Moderation\Support\ContentEditPolicy;
use Spatie\LaravelData\Optional;

/**
 * The seller edits their used item. Changing the price or whether it is negotiable, or removing
 * or reordering photos, keeps a published item public; any other field or a new photo sends it
 * back to review, hidden until a moderator approves it. A sold or archived item is history:
 * nothing of it changes, its photos included (EditContent refuses before anything is touched).
 */
final readonly class UpdateUsedItem
{
    /** The columns a change of price or of "negotiable" writes: alone, they need no review. */
    private const array KEEPS_PUBLIC = ['price', 'currency', 'negotiable'];

    public function __construct(
        private ArrangeCollection $arrangeCollection,
        private EditContent $editContent,
    ) {}

    public function handle(UsedItem $item, User $owner, UsedItemChanges $changes): UsedItem
    {
        $this->editContent->handle($item, $owner, new ContentEditPolicy(self::KEEPS_PUBLIC), function (UsedItem $locked) use ($owner, $changes): ContentEdit {
            $locked->fill($changes->attributes());

            if ($locked->isDirty('district_id')) {
                $locked->forceFill(['city_id' => District::query()->whereKey($locked->district_id)->value('city_id')]);
            }

            $fields = array_keys($locked->getDirty());

            if ($changes->photos instanceof Optional) {
                return new ContentEdit($fields);
            }

            $arranged = $this->arrangeCollection->handle($locked, UsedItem::PHOTOS, $owner, $changes->photos);

            return new ContentEdit($fields, $arranged->changed, $arranged->added);
        });

        return $item;
    }
}
