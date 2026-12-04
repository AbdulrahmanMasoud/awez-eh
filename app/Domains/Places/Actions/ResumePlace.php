<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Places\Models\Place;

/**
 * The owner brings a paused place back: to the public, or to review if it changed meanwhile.
 */
final readonly class ResumePlace
{
    public function __construct(private ChangePlaceStatus $changePlaceStatus) {}

    public function handle(Place $place, User $owner): Place
    {
        return $this->changePlaceStatus->handle($place, ContentAction::Resume, $owner);
    }
}
