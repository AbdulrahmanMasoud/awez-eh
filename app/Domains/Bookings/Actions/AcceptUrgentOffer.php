<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Enums\UrgentNews;
use App\Domains\Bookings\Exceptions\UrgentClosed;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Bookings\Notifications\UrgentUpdate;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\Blocks;
use App\Domains\Services\Models\Provider;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The resident chooses one of the offers. In one transaction, under the booking's row lock: the
 * craftsman becomes the booking's counterpart, it is confirmed (their offer was their yes), and
 * its time and price become the offer's. Of two choices at once the second finds it closed.
 * From here it is an ordinary visit. The chosen craftsman and the others asked are told.
 */
final readonly class AcceptUrgentOffer
{
    public function __construct(private MoveBooking $moveBooking) {}

    public function handle(User $resident, Booking $booking, Provider $provider): Booking
    {
        return DB::transaction(function () use ($resident, $booking, $provider): Booking {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isSeekingCraftsman()) {
                throw new UrgentClosed;
            }

            $offer = $locked->dispatches()
                ->where('provider_id', $provider->id)
                ->where('answer', UrgentAnswer::Offer)
                ->lockForUpdate()
                ->first();
            $craftsman = $provider->user;

            // An offer of an account that is gone, or that blocked the resident since, is not there.
            if (! $offer instanceof UrgentDispatch || ! $craftsman instanceof User || ! $craftsman->isActive() || Blocks::between($craftsman->id, $resident->id)) {
                throw new ModelNotFoundException()->setModel(Provider::class, [$provider->id]);
            }

            $now = Date::now();
            $offer->forceFill(['accepted_at' => $now])->save();

            $locked->estimated_price = $offer->price;
            $locked->forceFill([
                'bookable_id' => $provider->id,
                'counterpart_id' => $craftsman->id,
                // When the craftsman said they would arrive.
                'scheduled_at' => $now->copy()->addMinutes((int) $offer->eta_minutes),
            ])->save();

            $confirmed = $this->moveBooking->handle($locked, BookingMove::Confirm, BookingActor::Counterpart, $craftsman);

            $craftsman->notify(new UrgentUpdate($locked->id, UrgentNews::Accepted));
            $this->tellOthers($locked, $offer);

            return $confirmed;
        });
    }

    /** Everyone asked hears it is taken, the ones who missed their window too; those who said no are left alone. */
    private function tellOthers(Booking $booking, UrgentDispatch $chosen): void
    {
        $booking->dispatches()
            ->whereKeyNot($chosen->id)
            ->where(fn ($asked) => $asked->whereNull('answer')->orWhere('answer', '!=', UrgentAnswer::Decline))
            ->with('provider.user')
            ->get()
            ->each(fn (UrgentDispatch $dispatch) => $dispatch->provider?->user?->notify(new UrgentUpdate($booking->id, UrgentNews::Taken)));

        $booking->dispatches()->whereNull('answer')->update(['answer' => UrgentAnswer::Timeout, 'answered_at' => Date::now()]);
    }
}
