<?php

declare(strict_types=1);

namespace App\Domains\Identity\Contracts;

use App\Domains\Identity\Data\PhoneChallenge;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Models\User;
use App\Exceptions\InvalidPhoneNumber;
use App\Support\PhoneNumber;

/**
 * Starts proving a number (ADR 0003): an account confirming it, or, with no account, someone
 * signing in with it (step 4.5). The `log` driver writes the code to its own log for the resident
 * to type; the `whatsapp_inbound` driver hands the app a pre-filled WhatsApp message and confirms
 * the sender's number when our webhook receives it, so a confirmation may start with no number
 * at all; the `static_code` driver asks for the code the owner set, for the numbers it allows.
 * The endpoints stay the same.
 * Rate limits and the number being taken are checked before a driver is asked.
 */
interface PhoneVerifier
{
    public function driver(): PhoneVerificationDriver;

    /**
     * @param  User|null  $user  None for a sign-in.
     * @param  PhoneNumber|null  $phone  None only for a confirmation on a driver that learns the number from the sender.
     *
     * @throws InvalidPhoneNumber When the driver needs a number and got none.
     */
    public function start(?User $user, ?PhoneNumber $phone, string $ipAddress): PhoneChallenge;
}
