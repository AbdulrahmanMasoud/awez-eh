<?php

declare(strict_types=1);

namespace App\Domains\Identity\Enums;

/**
 * How our replies on WhatsApp are sent: `log` writes them to the `whatsapp` log, `cloud` calls
 * Meta's WhatsApp Cloud API.
 */
enum WhatsappClientDriver: string
{
    case Log = 'log';
    case Cloud = 'cloud';
}
