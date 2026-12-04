<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Places\Models\Place;

/**
 * A moderator publishes a place waiting for review.
 */
final readonly class ApprovePlace
{
    public function __construct(private ChangePlaceStatus $changePlaceStatus) {}

    public function handle(Place $place, User $moderator): Place
    {
        return $this->changePlaceStatus->handle($place, ContentAction::Approve, $moderator);
    }
}
