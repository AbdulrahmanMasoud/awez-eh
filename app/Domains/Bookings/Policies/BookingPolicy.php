<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Policies;

use App\Domains\Bookings\Models\Booking;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Support\AdminArea;
use Illuminate\Auth\Access\Response;

/**
 * What a resident may do with a booking through the API: its resident and its counterpart see it
 * and move it (through BookingStateMachine, in step 3.1). A brokered viewing has no counterpart:
 * the platform runs it in Filament.
 */
final class BookingPolicy
{
    /** الحجوزات in the panel: every booking, or the brokered viewings only for the sales team. */
    public function viewAny(User $user): bool
    {
        return $user->mayAdminister(AdminPermissions::for('ViewAny', 'Booking'))
            || $user->mayAdminister(AdminPermissions::for('ViewBrokered', 'Booking'));
    }

    public function view(?User $user, Booking $booking): Response
    {
        if (AdminArea::isActive()) {
            return $this->administers($user, $booking) ? Response::allow() : Response::deny();
        }

        return $this->isParty($user, $booking) ? Response::allow() : Response::denyAsNotFound();
    }

    /** A booking is made by a resident, through the API: never in the panel. */
    public function create(User $user): bool
    {
        return false;
    }

    /** Moving it or giving it a new time through the API: its two parties. */
    public function update(User $user, Booking $booking): Response
    {
        if (AdminArea::isActive()) {
            return Response::deny();
        }

        return $this->isParty($user, $booking) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Following an urgent request and choosing among its offers: the resident who made it. To
     * anyone else, the craftsmen asked included, this side of it does not exist.
     */
    public function chooseCraftsman(User $user, Booking $booking): Response
    {
        return ! AdminArea::isActive() && $booking->is_urgent && $booking->resident_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Nobody deletes a booking: its events are history.
     */
    public function delete(User $user, Booking $booking): bool
    {
        return false;
    }

    /** Answering, ending or moving a brokered viewing as the platform, in the panel. */
    public function runBrokered(User $user, Booking $booking): bool
    {
        return $booking->isBrokeredViewing() && $user->mayAdminister(AdminPermissions::for('RunBrokered', 'Booking'));
    }

    /** The resident's full number, to arrange a brokered viewing: logged each time. */
    public function revealResidentPhone(User $user, Booking $booking): bool
    {
        return $booking->isBrokeredViewing() && $user->mayAdminister(AdminPermissions::for('RevealResidentPhone', 'Booking'));
    }

    private function administers(?User $user, Booking $booking): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        return $user->mayAdminister(AdminPermissions::for('View', 'Booking'))
            || ($booking->isBrokeredViewing() && $user->mayAdminister(AdminPermissions::for('ViewBrokered', 'Booking')));
    }

    /** To anyone but its two parties a booking does not exist. */
    private function isParty(?User $user, Booking $booking): bool
    {
        return $user instanceof User && in_array($user->id, [$booking->resident_id, $booking->counterpart_id], true);
    }
}
