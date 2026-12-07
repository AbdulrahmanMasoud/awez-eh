<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Data\NewUrgentRequest;
use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingKind;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Exceptions\TooManyUrgentRequests;
use App\Domains\Bookings\Exceptions\UrgentAlreadyOpen;
use App\Domains\Bookings\Exceptions\UrgentUnavailable;
use App\Domains\Bookings\Jobs\DispatchUrgent;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Identity\Exceptions\PhoneRequired;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\AttachUploads;
use App\Domains\Services\Models\Provider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * "A craftsman in 30 minutes": a visit asked for now, of a trade, with nobody chosen yet. The
 * nearest available craftsmen are asked once it is saved (DispatchUrgentBooking). The hours and
 * limits of ordinary bookings do not apply: it has its own.
 */
final readonly class RequestUrgentVisit
{
    private const int DAY_IN_HOURS = 24;

    public function __construct(
        private UrgentSettings $settings,
        private RecordBookingEvent $recordBookingEvent,
        private AttachUploads $attachUploads,
    ) {}

    public function handle(User $resident, NewUrgentRequest $data): Booking
    {
        if (! Config::boolean('awez.features.urgent')) {
            throw new UrgentUnavailable;
        }

        if ($resident->needsPhone()) {
            throw new PhoneRequired;
        }

        $booking = DB::transaction(function () use ($resident, $data): Booking {
            $this->enforceLimits($resident);

            $booking = new Booking([
                'scheduled_at' => Date::now(),
                'note' => $data->note,
                'address_note' => $data->addressNote,
                'location' => $data->location,
                'is_urgent' => true,
            ]);
            $booking->forceFill([
                'kind' => BookingKind::ServiceVisit,
                'bookable_type' => new Provider()->getMorphClass(),
                'trade_id' => $data->tradeId,
                'resident_id' => $resident->id,
                'status' => BookingStatus::Requested,
            ])->save();

            $this->recordBookingEvent->status($booking, null, BookingStatus::Requested, BookingActor::Resident, $resident);
            $this->attachUploads->handle($booking, Booking::PHOTOS, $resident, $data->photos);

            return $booking;
        });

        DispatchUrgent::dispatch($booking->id);

        return $booking;
    }

    /**
     * The account's row is locked first, so two requests at once cannot pass a limit together.
     */
    private function enforceLimits(User $resident): void
    {
        User::query()->whereKey($resident->id)->lockForUpdate()->first();

        if ($resident->residentBookings()->seekingCraftsman()->exists()) {
            throw new UrgentAlreadyOpen;
        }

        $today = $resident->residentBookings()
            ->where('is_urgent', true)
            ->where('created_at', '>', Date::now()->subHours(self::DAY_IN_HOURS))
            ->count();

        if ($today >= $this->settings->requests_per_day) {
            throw new TooManyUrgentRequests($this->settings->requests_per_day);
        }
    }
}
