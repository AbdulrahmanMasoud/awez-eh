<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Places\Models\Place;

/**
 * A moderator takes a published place down, with the reason its owner reads.
 */
final readonly class TakeDownPlace
{
    public function __construct(private ChangePlaceStatus $changePlaceStatus) {}

    public function handle(Place $place, User $moderator, string $reason): Place
    {
        return $this->changePlaceStatus->handle($place, ContentAction::TakeDown, $moderator, $reason);
    }
}
