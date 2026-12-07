<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Data\NewBooking;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Commissions\Actions\RecordLead;
use App\Domains\Commissions\Enums\LeadChannel;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\Blocks;
use App\Domains\Moderation\Exceptions\ActionNotAllowed;
use App\Domains\RealEstate\Models\Property;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * A resident asks to see a published property.
 *
 * - A property the platform brokers has no counterpart: the sales team answers in the panel, the
 *   owner is never involved, and **the lead is written in the same transaction** (invariant 2):
 *   if the lead cannot be written, there is no booking.
 * - Otherwise its owner is the counterpart and answers in the app. With a block between the two,
 *   whoever blocked, the property is not there for the resident.
 *
 * Nobody books a viewing of their own property.
 */
final readonly class BookViewing
{
    public function __construct(
        private OpenBooking $openBooking,
        private RecordLead $recordLead,
    ) {}

    public function handle(User $resident, Property $property, NewBooking $data): Booking
    {
        if (! $property->contentState()->status->isPublic()) {
            throw new ModelNotFoundException()->setModel(Property::class, [$property->id]);
        }

        if ($property->user_id === $resident->id) {
            throw new ActionNotAllowed([]);
        }

        if ($property->brokered) {
            return DB::transaction(function () use ($resident, $property, $data): Booking {
                $booking = $this->openBooking->handle($resident, $property, null, $data);
                $this->recordLead->handle($property, $resident, LeadChannel::Viewing, $booking);

                return $booking;
            });
        }

        $owner = $property->user;

        if (! $owner instanceof User || ! $owner->isActive() || Blocks::between($owner->id, $resident->id)) {
            throw new ModelNotFoundException()->setModel(Property::class, [$property->id]);
        }

        return $this->openBooking->handle($resident, $property, $owner, $data);
    }
}
