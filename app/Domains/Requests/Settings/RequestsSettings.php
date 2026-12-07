<?php

declare(strict_types=1);

namespace App\Domains\Requests\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * What an admin tunes for requests (إعدادات الطلبات): how long a request stays open, how many an
 * account may have, and how far from a request a place or a property is still told about it.
 * Defaults are in database/settings.
 */
final class RequestsSettings extends Settings
{
    /** Days a new request stays open before the hourly job marks it expired. */
    public int $expires_after_days;

    /** Open requests one account may have at once. */
    public int $open_requests_per_account;

    /** Requests one account may write in 24 hours. */
    public int $new_requests_per_day;

    /**
     * Kilometres from a request within which a place's or a property's owner is told, beside
     * those in its district. Craftsmen have their own service radius instead.
     */
    public int $match_radius_km;

    public static function group(): string
    {
        return 'requests';
    }

    /**
     * @return array{expires_after_days: int, open_requests_per_account: int, new_requests_per_day: int, match_radius_km: int}
     */
    public function values(): array
    {
        return [
            'expires_after_days' => $this->expires_after_days,
            'open_requests_per_account' => $this->open_requests_per_account,
            'new_requests_per_day' => $this->new_requests_per_day,
            'match_radius_km' => $this->match_radius_km,
        ];
    }
}
