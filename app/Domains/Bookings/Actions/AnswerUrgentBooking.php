<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Enums\UrgentNews;
use App\Domains\Bookings\Exceptions\UrgentAlreadyAnswered;
use App\Domains\Bookings\Exceptions\UrgentClosed;
use App\Domains\Bookings\Exceptions\UrgentWindowClosed;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Bookings\Notifications\UrgentUpdate;
use App\Domains\Bookings\Support\UrgentRounds;
use App\Domains\Identity\Models\User;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * A craftsman who was asked about an urgent request answers it, once and inside their window by
 * the server's clock: an offer (when they would arrive, and a price unless it waits for the
 * inspection) or a no. The booking's row is locked first, as everywhere, so an answer and the
 * resident's choice never cross.
 */
final readonly class AnswerUrgentBooking
{
    public function __construct(
        private UrgentRounds $rounds,
        private DispatchUrgentBooking $dispatchUrgentBooking,
    ) {}

    public function handle(User $craftsman, Booking $booking, UrgentAnswer $answer, ?int $etaMinutes = null, ?Money $price = null): UrgentDispatch
    {
        $dispatch = $this->answer($craftsman, $booking, $answer, $etaMinutes, $price);

        if ($answer === UrgentAnswer::Offer) {
            $booking->resident?->notify(new UrgentUpdate($booking->id, UrgentNews::Offered));

            return $dispatch;
        }

        // When everyone asked said no, the next are asked now.
        $this->dispatchUrgentBooking->handle($booking->id);

        return $dispatch;
    }

    private function answer(User $craftsman, Booking $booking, UrgentAnswer $answer, ?int $etaMinutes, ?Money $price): UrgentDispatch
    {
        return DB::transaction(function () use ($craftsman, $booking, $answer, $etaMinutes, $price): UrgentDispatch {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $dispatch = UrgentDispatch::query()
                ->where('booking_id', $locked->id)
                ->whereRelation('provider', 'user_id', $craftsman->id)
                ->lockForUpdate()
                ->first() ?? throw new ModelNotFoundException()->setModel(Booking::class, [$booking->id]);

            if (! $locked->isSeekingCraftsman()) {
                throw new UrgentClosed;
            }

            $now = CarbonImmutable::instance(Date::now());

            if ($dispatch->answer === UrgentAnswer::Timeout || ($dispatch->answer === null && ! $this->rounds->mayAnswer($dispatch->notified_at, $now))) {
                throw new UrgentWindowClosed;
            }

            if ($dispatch->answer !== null) {
                throw new UrgentAlreadyAnswered;
            }

            $dispatch->forceFill([
                'answer' => $answer,
                'answered_at' => $now,
                'eta_minutes' => $etaMinutes,
                'price' => $price,
            ])->save();

            return $dispatch;
        });
    }
}
