<?php

declare(strict_types=1);

namespace App\Domains\Identity\Enums;

/**
 * How a number is confirmed (ADR 0003): `log` while building, `whatsapp_inbound` from step 4.3b,
 * and `static_code` until WhatsApp is set up (step 4.5): a code the owner sets in the panel, for
 * the numbers they allow, until an end date.
 */
enum PhoneVerificationDriver: string
{
    case Log = 'log';
    case WhatsappInbound = 'whatsapp_inbound';
    case StaticCode = 'static_code';

    /** The resident types a code back: knowing it is the proof. On WhatsApp the sender is. */
    public function isTyped(): bool
    {
        return $this !== self::WhatsappInbound;
    }
}
