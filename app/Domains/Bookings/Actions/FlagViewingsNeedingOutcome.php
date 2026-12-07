<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\BookingKind;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use Illuminate\Support\Facades\Date;

/**
 * A confirmed viewing whose time passed a day ago is marked as waiting for its outcome, for the
 * panel to ask what happened. Nothing is completed automatically: a viewing that took place is a
 * step toward a commission, and only a person knows whether it did. One UPDATE of the rows not
 * yet marked: running it again changes nothing.
 */
final readonly class FlagViewingsNeedingOutcome
{
    private const int AFTER_HOURS = 24;

    public function handle(): int
    {
        $now = Date::now();

        return Booking::query()
            ->where('kind', BookingKind::PropertyViewing)
            ->where('status', BookingStatus::Confirmed)
            ->whereNull('outcome_due_at')
            ->where('scheduled_at', '<=', $now->copy()->subHours(self::AFTER_HOURS))
            ->toBase()
            ->update(['outcome_due_at' => $now, 'updated_at' => $now]);
    }
}
