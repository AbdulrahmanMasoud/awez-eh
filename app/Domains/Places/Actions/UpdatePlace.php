<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\ArrangeCollection;
use App\Domains\Moderation\Actions\EditContent;
use App\Domains\Moderation\Support\ContentEdit;
use App\Domains\Moderation\Support\ContentEditPolicy;
use App\Domains\Places\Data\PlaceChanges;
use App\Domains\Places\Models\Place;
use Spatie\LaravelData\Optional;

/**
 * The owner edits their place. Changing only the phone, the WhatsApp number or "delivers", or
 * removing or reordering photos, keeps a published place public; anything else (the name, the
 * category, the description, the district, the address, the pin, a new logo, cover or photo)
 * sends it back to review, hidden until a moderator approves it (DECISIONS 129). Hours, items and
 * offers have their own Actions and are never reviewed. An archived place is not edited.
 */
final readonly class UpdatePlace
{
    /** What may change on a published place without a new review. */
    private const array KEEPS_PUBLIC = ['phone', 'whatsapp', 'delivers'];

    public function __construct(
        private ArrangeCollection $arrangeCollection,
        private EditContent $editContent,
    ) {}

    public function handle(Place $place, User $owner, PlaceChanges $changes): Place
    {
        $this->editContent->handle($place, $owner, new ContentEditPolicy(self::KEEPS_PUBLIC), function (Place $locked) use ($owner, $changes): ContentEdit {
            $locked->fill($changes->attributes());

            if ($locked->isDirty('district_id')) {
                $locked->forceFill(['city_id' => District::query()->whereKey($locked->district_id)->value('city_id')]);
            }

            // The search text follows the name and the description: it is not a change of its own.
            $fields = array_values(array_diff(array_keys($locked->getDirty()), ['search_text']));

            [$logoChanged, $logoAdded] = $this->arrange($locked, Place::LOGO, $owner, $this->single($changes->logo));
            [$coverChanged, $coverAdded] = $this->arrange($locked, Place::COVER, $owner, $this->single($changes->cover));
            [$photosChanged, $photosAdded] = $this->arrange($locked, Place::PHOTOS, $owner, $changes->photos instanceof Optional ? null : $changes->photos);

            return new ContentEdit($fields, $logoChanged || $coverChanged || $photosChanged, $logoAdded || $coverAdded || $photosAdded);
        });

        return $place;
    }

    /**
     * A single picture as the list ArrangeCollection takes: untouched, removed, or that one.
     *
     * @return list<string>|null
     */
    private function single(string|Optional|null $id): ?array
    {
        return match (true) {
            $id instanceof Optional => null,
            $id === null => [],
            default => [$id],
        };
    }

    /**
     * @param  list<string>|null  $ids  Null leaves the collection as it is.
     * @return array{bool, bool} Whether its files changed at all, and whether new ones were added.
     */
    private function arrange(Place $place, string $collection, User $owner, ?array $ids): array
    {
        if ($ids === null) {
            return [false, false];
        }

        $arranged = $this->arrangeCollection->handle($place, $collection, $owner, $ids);

        return [$arranged->changed, $arranged->added];
    }
}
