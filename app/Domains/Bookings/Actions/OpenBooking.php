<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Data\NewBooking;
use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingKind;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Events\BookingRequested;
use App\Domains\Bookings\Exceptions\AlreadyBooked;
use App\Domains\Bookings\Exceptions\BadBookingTime;
use App\Domains\Bookings\Exceptions\TooManyOpenBookings;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Settings\BookingsSettings;
use App\Domains\Bookings\Support\BookingWindow;
use App\Domains\Identity\Exceptions\PhoneRequired;
use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Writes a new booking and the first step of its timeline: what BookViewing and BookVisit share.
 * It needs a confirmed number, a time inside the settings' window, and room within the
 * resident's limits, counted under a lock on the account so two calls cannot pass together.
 */
final readonly class OpenBooking
{
    public function __construct(
        private BookingsSettings $settings,
        private RecordBookingEvent $recordBookingEvent,
    ) {}

    public function handle(User $resident, Property|Provider $bookable, ?User $counterpart, NewBooking $data): Booking
    {
        if ($resident->needsPhone()) {
            throw new PhoneRequired;
        }

        $this->checkTime($data->scheduledAt, $this->settings);

        return DB::transaction(function () use ($resident, $bookable, $counterpart, $data): Booking {
            $this->enforceLimits($resident, $bookable);

            $booking = new Booking([
                'scheduled_at' => $data->scheduledAt,
                'note' => $data->note,
                'address_note' => $data->addressNote,
                'location' => $data->location,
                'estimated_price' => $data->estimatedPrice,
                // Urgent bookings come from the dispatch of step 4.2.
                'is_urgent' => false,
            ]);
            $booking->forceFill([
                'kind' => $bookable instanceof Property ? BookingKind::PropertyViewing : BookingKind::ServiceVisit,
                'bookable_type' => $bookable->getMorphClass(),
                'bookable_id' => $bookable->id,
                'resident_id' => $resident->id,
                'counterpart_id' => $counterpart?->id,
                'request_reply_id' => $data->requestReplyId,
                'status' => BookingStatus::Requested,
            ])->save();

            $this->recordBookingEvent->status($booking, null, BookingStatus::Requested, BookingActor::Resident, $resident);

            BookingRequested::dispatch($booking->id);

            return $booking;
        });
    }

    public static function window(BookingsSettings $settings): BookingWindow
    {
        return new BookingWindow(
            $settings->day_starts_at_hour,
            $settings->day_ends_at_hour,
            $settings->book_ahead_days,
            Config::string('awez.display_timezone'),
        );
    }

    /** Shared with a new time for an existing booking. */
    public function checkTime(CarbonImmutable $at, BookingsSettings $settings): void
    {
        $window = self::window($settings);
        $problem = $window->problemWith($at, CarbonImmutable::instance(Date::now()));

        if ($problem !== null) {
            throw new BadBookingTime($problem, $window);
        }
    }

    private function enforceLimits(User $resident, Property|Provider $bookable): void
    {
        User::query()->whereKey($resident->id)->lockForUpdate()->first();

        $open = $resident->residentBookings()->open();

        if ($open->clone()->where('bookable_type', $bookable->getMorphClass())->where('bookable_id', $bookable->id)->count() >= $this->settings->open_bookings_per_pair) {
            throw new AlreadyBooked;
        }

        if ($open->count() >= $this->settings->open_bookings_per_resident) {
            throw new TooManyOpenBookings($this->settings->open_bookings_per_resident);
        }
    }
}
