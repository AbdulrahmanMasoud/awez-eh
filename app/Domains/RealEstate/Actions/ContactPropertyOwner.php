<?php

declare(strict_types=1);

namespace App\Domains\RealEstate\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Actions\RevealOwnerContact;
use App\Domains\Moderation\Data\OwnerContact;
use App\Domains\RealEstate\Exceptions\ContactThroughPlatform;
use App\Domains\RealEstate\Models\Property;

/**
 * A signed-in resident asks how to reach a property's owner. A brokered property's owner is never
 * reachable directly (invariant 2): the app opens a chat or books a viewing instead. For the
 * others, the reveal every kind shares.
 */
final readonly class ContactPropertyOwner
{
    public function __construct(private RevealOwnerContact $revealOwnerContact) {}

    public function handle(Property $property, User $asker): OwnerContact
    {
        if ($property->brokered) {
            throw new ContactThroughPlatform;
        }

        return $this->revealOwnerContact->handle($property->user, $asker);
    }
}
