<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Enums;

/**
 * What a moderator decides about an item's reports: nothing was wrong (the reports are
 * dismissed, and a hidden item shows again), or something was (the item is acted on, and the
 * reports are resolved).
 */
enum ReportDecision: string
{
    case Dismiss = 'dismiss';
    case Act = 'act';

    public function status(): ReportStatus
    {
        return match ($this) {
            self::Dismiss => ReportStatus::Dismissed,
            self::Act => ReportStatus::Resolved,
        };
    }
}
