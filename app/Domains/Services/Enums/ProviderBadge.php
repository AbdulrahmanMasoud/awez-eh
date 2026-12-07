<?php

declare(strict_types=1);

namespace App\Domains\Services\Enums;

/**
 * What a craftsman's profile may carry. `verified` is decided by a moderator (step 2.3); the
 * other three are earned, by BadgeRules.
 */
enum ProviderBadge: string
{
    case Verified = 'verified';
    case QuickReply = 'quick_reply';
    case ManyJobs = 'many_jobs';
    case TopRated = 'top_rated';

    public function label(): string
    {
        return (string) __("services.badges.{$this->value}");
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
