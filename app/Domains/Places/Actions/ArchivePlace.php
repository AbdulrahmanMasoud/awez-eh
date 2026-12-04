<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Places\Models\Place;

/**
 * The owner closes a place for good.
 */
final readonly class ArchivePlace
{
    public function __construct(private ChangePlaceStatus $changePlaceStatus) {}

    public function handle(Place $place, User $owner): Place
    {
        return $this->changePlaceStatus->handle($place, ContentAction::Archive, $owner);
    }
}
