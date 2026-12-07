<?php

declare(strict_types=1);

namespace App\Domains\Requests\Enums;

/**
 * What the text filter refuses in a request or a reply: contact goes through profiles and chat.
 */
enum ContactDetail: string
{
    case Phone = 'phone';
    case Link = 'link';
}
