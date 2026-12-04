<?php

declare(strict_types=1);

namespace App\Domains\RealEstate\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Actions\ChangeContentStatus;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\RealEstate\Events\PropertyApproved;
use App\Domains\RealEstate\Events\PropertyArchived;
use App\Domains\RealEstate\Events\PropertyPaused;
use App\Domains\RealEstate\Events\PropertyRejected;
use App\Domains\RealEstate\Events\PropertyRented;
use App\Domains\RealEstate\Events\PropertyResumed;
use App\Domains\RealEstate\Events\PropertySold;
use App\Domains\RealEstate\Events\PropertySubmitted;
use App\Domains\RealEstate\Events\PropertyTakenDown;
use App\Domains\RealEstate\Models\Property;

/**
 * Moves a property as ContentStatusMachine allows, through the transition every moderated kind
 * shares (ChangeContentStatus), with real estate's own event per action. The named Actions
 * (SubmitProperty, ApproveProperty, ...) call it; who may act at all is the caller's policy check.
 */
final readonly class ChangePropertyStatus
{
    private const array EVENTS = [
        ContentAction::Submit->value => PropertySubmitted::class,
        ContentAction::Approve->value => PropertyApproved::class,
        ContentAction::Reject->value => PropertyRejected::class,
        ContentAction::TakeDown->value => PropertyTakenDown::class,
        ContentAction::Pause->value => PropertyPaused::class,
        ContentAction::Resume->value => PropertyResumed::class,
        ContentAction::MarkSold->value => PropertySold::class,
        ContentAction::MarkRented->value => PropertyRented::class,
        ContentAction::Archive->value => PropertyArchived::class,
    ];

    public function __construct(private ChangeContentStatus $changeContentStatus) {}

    public function handle(Property $property, ContentAction $action, User $by, ?string $reason = null): Property
    {
        $this->changeContentStatus->handle($property, $action, $by, $reason, self::EVENTS);

        return $property;
    }
}
