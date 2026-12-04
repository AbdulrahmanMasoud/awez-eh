<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Actions;

use App\Domains\Identity\Models\User;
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
    public function handle(?User $owner): OwnerContact
    {
        $phone = $owner?->phone;

        if (! $phone instanceof PhoneNumber) {
            throw new ContactUnavailable;
        }

        return new OwnerContact($phone);
    }
}
