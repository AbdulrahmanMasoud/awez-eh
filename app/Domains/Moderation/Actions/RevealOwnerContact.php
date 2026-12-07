<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\Blocks;
use App\Domains\Moderation\Data\OwnerContact;
use App\Domains\Moderation\Exceptions\ContactUnavailable;
use App\Support\PhoneNumber;

/**
 * A signed-in resident asks how to reach the owner of published content: the owner's confirmed
 * number and a WhatsApp link. The same for every kind the platform does not broker; a domain that
 * brokers (real estate) refuses first, in its own Action (invariant 2). The route is rate limited
 * (`contact`), and its policy answers only for published content.
 */
final readonly class RevealOwnerContact
{
    public function handle(?User $owner, User $asker): OwnerContact
    {
        $phone = $owner?->phone;

        // With a block between the two, whoever blocked, the number is not given: the asker reads
        // the same answer as for an owner with no number, so neither learns of the block.
        if (! $owner instanceof User || ! $phone instanceof PhoneNumber || Blocks::between($owner->id, $asker->id)) {
            throw new ContactUnavailable;
        }

        return new OwnerContact($phone);
    }
}
