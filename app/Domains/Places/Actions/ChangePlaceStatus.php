<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Actions\ChangeContentStatus;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Places\Events\PlaceApproved;
use App\Domains\Places\Events\PlaceArchived;
use App\Domains\Places\Events\PlacePaused;
use App\Domains\Places\Events\PlaceRejected;
use App\Domains\Places\Events\PlaceResumed;
use App\Domains\Places\Events\PlaceSubmitted;
use App\Domains\Places\Events\PlaceTakenDown;
use App\Domains\Places\Models\Place;

/**
 * Moves a place as ContentStatusMachine allows, through the transition every moderated kind
 * shares (ChangeContentStatus), with this domain's own event per action. A place is neither sold
 * nor rented, so those two actions have no event: the machine refuses them first.
 */
final readonly class ChangePlaceStatus
{
    private const array EVENTS = [
        ContentAction::Submit->value => PlaceSubmitted::class,
        ContentAction::Approve->value => PlaceApproved::class,
        ContentAction::Reject->value => PlaceRejected::class,
        ContentAction::TakeDown->value => PlaceTakenDown::class,
        ContentAction::Pause->value => PlacePaused::class,
        ContentAction::Resume->value => PlaceResumed::class,
        ContentAction::Archive->value => PlaceArchived::class,
    ];

    public function __construct(private ChangeContentStatus $changeContentStatus) {}

    public function handle(Place $place, ContentAction $action, User $by, ?string $reason = null): Place
    {
        $this->changeContentStatus->handle($place, $action, $by, $reason, self::EVENTS);

        return $place;
    }
}
