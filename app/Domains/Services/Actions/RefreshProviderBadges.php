<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Reviews\Settings\ReviewsSettings;
use App\Domains\Services\Enums\ProviderBadge;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Support\BadgeRules;
use Illuminate\Support\Facades\DB;

/**
 * Works out a craftsman's earned badges again and keeps them on the profile, where the lists
 * read and filter them. Called when a number behind a badge changes (a booking answered, a job
 * completed, a review written, edited, hidden or restored) and once a day for everyone, since
 * the thresholds are settings. Writes only what differs, so running it again changes nothing.
 *
 * How long a booking waited for its answer: from when it was asked for to the first time the
 * craftsman confirmed or declined it. A booking the system declined because nobody answered
 * counts with the whole wait. One the resident cancelled first does not count.
 */
final readonly class RefreshProviderBadges
{
    public function __construct(private ReviewsSettings $settings) {}

    /**
     * @return list<ProviderBadge>
     */
    public function handle(Provider $provider): array
    {
        // Read again: the caller's copy may be older than the counters it just moved.
        $fresh = Provider::query()->select(['id', 'jobs_done', 'rating_sum', 'rating_count', 'badges', 'answer_seconds_median'])->find($provider->id);

        if (! $fresh instanceof Provider) {
            return [];
        }

        $waits = $this->answerSeconds($provider->id);
        $badges = $this->settings->badgeRules()->earned($waits, $fresh->jobs_done, $fresh->rating_sum, $fresh->rating_count);
        $names = array_map(static fn (ProviderBadge $badge): string => $badge->value, $badges);
        $doubled = BadgeRules::medianDoubled($waits);
        $median = $doubled === null ? null : intdiv($doubled, 2);

        if ($fresh->badges !== $names || $fresh->answer_seconds_median !== $median) {
            // Not through the model: the profile was not edited, and search does not index badges.
            Provider::query()->whereKey($provider->id)->toBase()->update([
                'badges' => json_encode($names, JSON_THROW_ON_ERROR),
                'answer_seconds_median' => $median,
            ]);
        }

        return $badges;
    }

    /**
     * @return list<int>
     */
    private function answerSeconds(string $providerId): array
    {
        $rows = DB::select(<<<'SQL'
            select greatest(0, floor(extract(epoch from (answer.created_at - bookings.created_at))))::int as seconds
            from bookings
            join lateral (
                select booking_events.created_at
                from booking_events
                where booking_events.booking_id = bookings.id
                  and booking_events.from_status = 'requested'
                  and booking_events.to_status in ('confirmed', 'declined')
                  and booking_events.actor_role in ('counterpart', 'system')
                order by booking_events.created_at, booking_events.id
                limit 1
            ) answer on true
            where bookings.bookable_type = ? and bookings.bookable_id = ?
            order by bookings.created_at desc, bookings.id desc
            limit ?
            SQL, [new Provider()->getMorphClass(), $providerId, $this->settings->quick_reply_sample]);

        $seconds = [];

        foreach ($rows as $row) {
            $value = ((array) $row)['seconds'] ?? null;

            if (is_numeric($value)) {
                $seconds[] = (int) $value;
            }
        }

        return $seconds;
    }
}
