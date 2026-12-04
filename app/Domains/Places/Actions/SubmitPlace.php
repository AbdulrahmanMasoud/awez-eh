<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Places\Models\Place;

/**
 * The owner sends a draft, or a rejected place they edited, to review.
 */
final readonly class SubmitPlace
{
    public function __construct(private ChangePlaceStatus $changePlaceStatus) {}

    public function handle(Place $place, User $owner): Place
    {
        return $this->changePlaceStatus->handle($place, ContentAction::Submit, $owner);
    }
}
