<?php

declare(strict_types=1);

namespace App\Domains\Identity\Enums;

/**
 * What a WhatsApp message we received came to (step 4.3b). Each has its own reply.
 */
enum WhatsappOutcome: string
{
    /** The code matched an open confirmation: the sender's number is the account's now. */
    case Confirmed = 'confirmed';
    /** A code that matches no open confirmation: wrong, expired, or out of attempts. */
    case CodeUnknown = 'code_unknown';
    /** The right code from another number than the one typed in the app. */
    case SenderMismatch = 'sender_mismatch';
    /** The sender's number is confirmed on another account. */
    case PhoneTaken = 'phone_taken';
    /** Too many wrong codes from this number in the last hour: nothing is matched. */
    case TooManyAttempts = 'too_many_attempts';
    /** A code from a number that is not an Egyptian mobile. */
    case UnsupportedNumber = 'unsupported_number';
    /** Anything else: a greeting, a question, a picture. */
    case Other = 'other';

    /** A sender guessing codes is counted by these. */
    public function isWrongCode(): bool
    {
        return in_array($this, [self::CodeUnknown, self::SenderMismatch], true);
    }

    /**
     * Replies that answer the sender's own action come every time; the automatic ones come at
     * most once a day per number, so we never fill a chat.
     */
    public function repliesOncePerDay(): bool
    {
        return in_array($this, [self::Other, self::TooManyAttempts, self::UnsupportedNumber], true);
    }
}
