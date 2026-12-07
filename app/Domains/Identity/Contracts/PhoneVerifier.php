<?php

declare(strict_types=1);

namespace App\Domains\Identity\Contracts;

use App\Domains\Identity\Data\PhoneChallenge;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Models\User;
use App\Exceptions\InvalidPhoneNumber;
use App\Support\PhoneNumber;

/**
 * Starts confirming a number (ADR 0003). The `log` driver writes the code to its own log for the
 * resident to type; the `whatsapp_inbound` driver hands the app a pre-filled WhatsApp
 * message and confirms the sender's number when our webhook receives it, so it may start with no
 * number at all. The endpoints stay the same.
 * Rate limits and the number being taken are checked before a driver is asked.
 */
interface PhoneVerifier
{
    public function driver(): PhoneVerificationDriver;

    /**
     * @param  PhoneNumber|null  $phone  None only for a driver that learns the number from the sender.
     *
     * @throws InvalidPhoneNumber When the driver needs a number and got none.
     */
    public function start(User $user, ?PhoneNumber $phone, string $ipAddress): PhoneChallenge;
}
