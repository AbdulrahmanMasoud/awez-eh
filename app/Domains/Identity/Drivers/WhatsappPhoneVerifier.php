<?php

declare(strict_types=1);

namespace App\Domains\Identity\Drivers;

use App\Domains\Identity\Contracts\PhoneVerifier;
use App\Domains\Identity\Data\PhoneChallenge;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Models\User;
use App\Support\PhoneNumber;

/**
 * Confirmation on WhatsApp (ADR 0003): the app opens a chat with our number with a message that
 * holds a one-time code, and the resident presses send. A conversation the resident starts costs
 * nothing. The webhook confirms the number the message came from, so the app may start without
 * asking for a number; when it gave one, only that number may send the code.
 */
final readonly class WhatsappPhoneVerifier implements PhoneVerifier
{
    /**
     * @param  string  $businessNumber  Our WhatsApp number: digits with the country code, no plus.
     */
    public function __construct(
        private PhoneCodeIssuer $codes,
        private string $businessNumber,
    ) {}

    public function driver(): PhoneVerificationDriver
    {
        return PhoneVerificationDriver::WhatsappInbound;
    }

    public function start(?User $user, ?PhoneNumber $phone, string $ipAddress): PhoneChallenge
    {
        $issued = $this->codes->issue($user, $phone, $this->driver(), $ipAddress);
        // In the resident's language, saying what the code is for: they read it before pressing send.
        $message = $user instanceof User
            ? (string) __('identity.whatsapp.message', ['code' => $issued->code], $user->locale->value)
            : (string) __('identity.whatsapp.sign_in_message', ['code' => $issued->code]);

        return PhoneChallenge::whatsapp(
            "https://wa.me/{$this->businessNumber}?text=".rawurlencode($message),
            $issued->verification->expires_at,
            $user instanceof User ? null : $issued->verification->id,
        );
    }
}
