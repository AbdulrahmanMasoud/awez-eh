<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * What an admin tunes for reports (إعدادات البلاغات): how many an account may send a day, and
 * how many open reports hide content nobody reviewed before it showed. Defaults are in
 * database/settings.
 */
final class ModerationSettings extends Settings
{
    /** Reports one account may send in 24 hours. */
    public int $reports_per_day;

    /**
     * Open reports, from different accounts with confirmed numbers, that hide a request or a
     * reply at once until a moderator looks. Reviewed content is never hidden this way.
     */
    public int $hide_after_reports;

    public static function group(): string
    {
        return 'moderation';
    }

    /**
     * @return array{reports_per_day: int, hide_after_reports: int}
     */
    public function values(): array
    {
        return [
            'reports_per_day' => $this->reports_per_day,
            'hide_after_reports' => $this->hide_after_reports,
        ];
    }
}
