<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Data;

use App\Support\PhoneNumber;
use Spatie\LaravelData\Data;

/**
 * How to reach the owner of published content the platform does not broker.
 */
final class OwnerContact extends Data
{
    public function __construct(public readonly PhoneNumber $phone) {}

    /** WhatsApp's own link: the number in international form, digits only. */
    public function whatsappUrl(): string
    {
        return 'https://wa.me/'.ltrim($this->phone->e164(), '+');
    }
}
