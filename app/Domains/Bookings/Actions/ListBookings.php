<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Support\BookingRelations;
use App\Domains\Identity\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use InvalidArgumentException;

/**
 * An account's bookings on one side: those it made as a resident, or those made with it as the
 * owner or the craftsman. The latest asked for first, of one status or of all.
 */
final readonly class ListBookings
{
    public const int PAGE_SIZE = 20;

    /**
     * @param  BookingActor  $as  Resident or Counterpart: the side the account is on.
     * @return CursorPaginator<int, Booking>
     */
    public function handle(User $user, BookingActor $as, ?BookingStatus $status = null): CursorPaginator
    {
        $column = match ($as) {
            BookingActor::Resident => 'resident_id',
            BookingActor::Counterpart => 'counterpart_id',
            default => throw new InvalidArgumentException('Bookings are listed for one of their two parties.'),
        };

        return Booking::query()
            ->where($column, $user->id)
            ->when($status, fn ($bookings) => $bookings->where('status', $status))
            ->with(BookingRelations::SHOWN)
            // UUID v7 keys are time-ordered (DECISIONS 53).
            ->orderByDesc('id')
            ->cursorPaginate(self::PAGE_SIZE);
    }
}
