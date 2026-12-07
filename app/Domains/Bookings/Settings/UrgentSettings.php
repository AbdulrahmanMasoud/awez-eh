<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * The rules of "a craftsman in 30 minutes": how long a craftsman stays available, who is asked,
 * how long they have to answer, and how often a resident may ask.
 */
final class UrgentSettings extends Settings
{
    /** A craftsman's availability ends this many hours after they turned it on or renewed it. */
    public int $availability_hours;

    /** Only verified craftsmen may be available for urgent jobs. */
    public bool $require_verified;

    /** How long a craftsman has to answer an urgent request, in seconds. */
    public int $offer_window_seconds;

    /** How many craftsmen are asked in each round. */
    public int $providers_per_round;

    /** After this many rounds with no offer the request fails. */
    public int $max_rounds;

    /** The shortest and the longest time to arrive a craftsman may offer, in minutes. */
    public int $min_eta_minutes;

    public int $max_eta_minutes;

    /** Urgent requests one resident may make in 24 hours. */
    public int $requests_per_day;

    /** A request the resident chose nobody for is closed this many minutes after it was made. */
    public int $expire_minutes;

    public static function group(): string
    {
        return 'urgent';
    }

    /**
     * @return array{availability_hours: int, require_verified: bool, offer_window_seconds: int, providers_per_round: int, max_rounds: int, min_eta_minutes: int, max_eta_minutes: int, requests_per_day: int, expire_minutes: int}
     */
    public function values(): array
    {
        return [
            'availability_hours' => $this->availability_hours,
            'require_verified' => $this->require_verified,
            'offer_window_seconds' => $this->offer_window_seconds,
            'providers_per_round' => $this->providers_per_round,
            'max_rounds' => $this->max_rounds,
            'min_eta_minutes' => $this->min_eta_minutes,
            'max_eta_minutes' => $this->max_eta_minutes,
            'requests_per_day' => $this->requests_per_day,
            'expire_minutes' => $this->expire_minutes,
        ];
    }
}
