<?php

declare(strict_types=1);

namespace App\Domains\Identity\Drivers;

use App\Domains\Identity\Contracts\WhatsappClient;
use App\Support\PhoneNumber;
use Psr\Log\LoggerInterface;

/**
 * Writes what would be sent to the `whatsapp` log, with the number masked. Our replies hold no
 * code and nothing the resident wrote.
 */
final readonly class LogWhatsappClient implements WhatsappClient
{
    public function __construct(private LoggerInterface $log) {}

    public function sendText(PhoneNumber $to, string $body): void
    {
        $this->log->info('WhatsApp reply to {phone}: {body}', ['phone' => $to->mask(), 'body' => $body]);
    }
}
