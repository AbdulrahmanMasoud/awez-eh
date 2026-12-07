<?php

declare(strict_types=1);

namespace App\Domains\Identity\Contracts;

use App\Support\PhoneNumber;
use RuntimeException;

/**
 * Sends a text on WhatsApp from our business number. Used only to answer a message a resident
 * sent us, inside the free service window (ADR 0003): never to start a conversation.
 */
interface WhatsappClient
{
    /**
     * @throws RuntimeException When the message could not be handed to WhatsApp.
     */
    public function sendText(PhoneNumber $to, string $body): void;
}
