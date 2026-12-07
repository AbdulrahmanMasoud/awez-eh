<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Enums\UrgentNews;
use App\Domains\Bookings\Enums\UrgentStep;
use App\Domains\Bookings\Jobs\DispatchUrgent;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Bookings\Notifications\UrgentUpdate;
use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Bookings\Support\UrgentRounds;
use App\Domains\Identity\Enums\UserStatus;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\Blocks;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Support\Geo\Point;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Moves an urgent request on, whatever it needs now: asks the nearest available craftsmen of the
 * trade (round one), closes a round whose window ended and asks the next nearest, or gives up
 * when nobody is left, the last round passed, or the resident chose nobody in time.
 *
 * Idempotent: it reads what was already done under the booking's row lock, so a second run at
 * the same moment asks nobody twice. UrgentRounds decides; this only reads and writes.
 */
final readonly class DispatchUrgentBooking
{
    public function __construct(
        private UrgentSettings $settings,
        private UrgentRounds $rounds,
        private MoveBooking $moveBooking,
    ) {}

    public function handle(string $bookingId): UrgentStep
    {
        return DB::transaction(function () use ($bookingId): UrgentStep {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->first();

            if (! $booking instanceof Booking || ! $booking->isSeekingCraftsman()) {
                return UrgentStep::Hold;
            }

            $now = CarbonImmutable::instance(Date::now());
            $this->closePassedWindows($booking, $now);

            $lastRound = $booking->dispatches()->max('round');
            $round = is_numeric($lastRound) ? (int) $lastRound : 0;
            $latest = $booking->dispatches()->where('round', $round);
            $askedAt = $latest->clone()->min('notified_at');

            $step = $this->rounds->step(
                $round,
                is_string($askedAt) ? CarbonImmutable::parse($askedAt, 'UTC') : $this->requestedAt($booking),
                $latest->clone()->whereNull('answer')->count(),
                $booking->dispatches()->where('answer', UrgentAnswer::Offer)->exists(),
                $this->requestedAt($booking),
                $now,
            );

            if ($step === UrgentStep::AskNext && $this->ask($booking, $round + 1, $now) === 0) {
                // Nobody is left to ask.
                $step = UrgentStep::GiveUp;
            }

            if ($step === UrgentStep::GiveUp) {
                $this->moveBooking->handle($booking, BookingMove::Decline, BookingActor::System);
            }

            return $step;
        });
    }

    private function requestedAt(Booking $booking): CarbonImmutable
    {
        return CarbonImmutable::instance($booking->created_at ?? Date::now());
    }

    /** Craftsmen who did not answer in their window are marked so, once. */
    private function closePassedWindows(Booking $booking, CarbonImmutable $now): void
    {
        $booking->dispatches()
            ->whereNull('answer')
            ->where('notified_at', '<=', $now->subSeconds($this->settings->offer_window_seconds))
            ->update(['answer' => UrgentAnswer::Timeout, 'answered_at' => $now]);
    }

    /**
     * @return int How many craftsmen were asked.
     */
    private function ask(Booking $booking, int $round, CarbonImmutable $now): int
    {
        $resident = $booking->resident;
        $pin = $booking->location;

        if (! $resident instanceof User || ! $pin instanceof Point) {
            return 0;
        }

        $nearest = $this->nearest($booking, $resident, $pin, $now);

        foreach ($nearest as $provider) {
            $away = $provider->getAttribute('away_m');
            $dispatch = new UrgentDispatch;
            $dispatch->forceFill([
                'booking_id' => $booking->id,
                'provider_id' => $provider->id,
                'round' => $round,
                'distance_m' => is_numeric($away) ? (int) $away : 0,
                'notified_at' => $now,
            ])->save();

            $provider->user?->notify(new UrgentUpdate($booking->id, UrgentNews::Asked));
        }

        if ($nearest->isNotEmpty()) {
            // The round is closed when its window ends; the sweep covers a job that never ran.
            DispatchUrgent::dispatch($booking->id)->delay($this->rounds->windowEndsAt($now));
        }

        return $nearest->count();
    }

    /**
     * The nearest craftsmen who may be asked, by where they are now, found in SQL: available (and
     * not past its hours), published, of the trade, reaching the pin from where they work, with an
     * active account, not asked before, not the resident, and with no block either way.
     *
     * @return Collection<int, Provider>
     */
    private function nearest(Booking $booking, User $resident, Point $pin, CarbonImmutable $now): Collection
    {
        $distance = 'ST_Distance(providers.current_location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography)';
        $from = [$pin->longitude, $pin->latitude];

        $query = Provider::query()
            ->published()
            ->where('providers.is_available', true)
            ->where('providers.available_since', '>', $now->subHours($this->settings->availability_hours))
            ->where('providers.user_id', '!=', $resident->id)
            ->when($this->settings->require_verified, fn (Builder $query) => $query->where('providers.verification', ProviderVerification::Verified))
            ->reaching($pin)
            ->whereExists(fn (BuilderContract $trades) => $trades->from('provider_trades')
                ->whereColumn('provider_trades.provider_id', 'providers.id')
                ->where('provider_trades.trade_id', $booking->trade_id))
            ->whereExists(fn (BuilderContract $accounts) => $accounts->from('users')
                ->whereColumn('users.id', 'providers.user_id')
                ->where('users.status', UserStatus::Active->value)
                ->whereNotNull('users.phone'))
            ->whereNotExists(fn (BuilderContract $asked) => $asked->from('urgent_dispatches')
                ->whereColumn('urgent_dispatches.provider_id', 'providers.id')
                ->where('urgent_dispatches.booking_id', $booking->id));

        return Blocks::hideEitherWay($query, $resident, 'user_id')
            ->select('providers.*')
            ->selectRaw("round({$distance})::integer as away_m", $from)
            ->orderByRaw($distance, $from)
            ->orderBy('providers.id')
            ->limit($this->settings->providers_per_round)
            ->with('user')
            ->get();
    }
}
