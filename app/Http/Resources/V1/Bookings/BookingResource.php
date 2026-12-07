<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Bookings;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingKind;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\BookingEvent;
use App\Domains\Bookings\Support\BookingMoves;
use App\Domains\Bookings\Support\BookingParties;
use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Reviews\Models\Review;
use App\Domains\Services\Models\Provider;
use App\Http\Resources\V1\Geography\LocationFields;
use App\Http\Resources\V1\Identity\PublicProfileFields;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A booking as one of its two parties reads it: what is booked, when, the other side, where it
 * stands, and what they may do next (`allowed_actions`).
 *
 * - A viewing the platform runs names the platform as the other side: nothing here names or
 *   reaches the property's owner (invariant 2), in the booking or on its timeline.
 * - Where to come (`address`) is the resident's home: the craftsman reads it only from the
 *   moment they confirm, never while the booking is only asked for, declined or cancelled.
 * - No phone numbers: each side reaches the other through "show number" on the property or the
 *   craftsman, which is counted and logged.
 *
 * @property Booking $resource
 */
final class BookingResource extends JsonResource
{
    /** While the booking is in one of these the craftsman reads where to come. */
    private const array ADDRESS_SHOWN_IN = [BookingStatus::Confirmed, BookingStatus::OnTheWay, BookingStatus::InProgress, BookingStatus::Completed];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $booking = $this->resource;
        $role = $viewer instanceof User ? BookingParties::roleOf($booking, $viewer) : null;
        $price = $booking->estimated_price;
        $resident = $booking->resident;
        $counterpart = $booking->counterpart;
        $review = $booking->review;

        return [
            'id' => $booking->id,
            'kind' => $booking->kind->value,
            'status' => $booking->status->value,
            'scheduled_at' => $booking->scheduled_at->toIso8601ZuluString(),
            'role' => $role?->value,
            'subject' => $this->subject(),
            'resident' => $resident instanceof User ? PublicProfileFields::of($resident) : null,
            // Nobody yet for an urgent request no craftsman took; the platform for a viewing it runs.
            'counterpart' => match (true) {
                $counterpart instanceof User => ['is_platform' => false, ...PublicProfileFields::of($counterpart)],
                $booking->isUnassignedUrgent() => null,
                default => PublicProfileFields::platform(),
            },
            'note' => $booking->note,
            'estimated_price' => $price instanceof Money ? ['amount' => (string) $price->getAmount(), 'currency' => $price->getCurrency()->getCurrencyCode()] : null,
            'is_urgent' => $booking->is_urgent,
            'request_reply_id' => $booking->request_reply_id,
            ...$this->address($role),
            'allowed_actions' => $this->allowedActions($role),
            // A completed visit the resident has not reviewed yet (the days it may be reviewed in are WriteReview's to check).
            'review' => $review instanceof Review ? ['id' => $review->id, 'rating' => $review->rating] : null,
            'can_review' => $role === BookingActor::Resident && $booking->kind === BookingKind::ServiceVisit && $booking->status === BookingStatus::Completed && ! $review instanceof Review,
            'created_at' => $booking->created_at?->toIso8601ZuluString(),
            // Loaded on the booking's own page only.
            ...($booking->relationLoaded('timeline')
                ? ['timeline' => $booking->timeline->map(fn (BookingEvent $event): array => $this->step($event))->values()->all()]
                : []),
        ];
    }

    /**
     * @return list<string>
     */
    private function allowedActions(?BookingActor $role): array
    {
        $booking = $this->resource;

        if (! $role instanceof BookingActor) {
            return [];
        }

        $allowed = resolve(BookingMoves::class)->allowedTo($role, $booking->kind, $booking->status);

        // An urgent request is for now: it has no time to move until a craftsman is chosen.
        return $booking->isUnassignedUrgent() ? array_values(array_diff($allowed, [BookingMoves::RESCHEDULE])) : $allowed;
    }

    /**
     * What is booked: enough to name it and open its page, which says the rest.
     *
     * @return array<string, mixed>|null
     */
    private function subject(): ?array
    {
        $bookable = $this->resource->bookable;

        return match (true) {
            $bookable instanceof Property => ['type' => 'property', 'id' => $bookable->id, 'title' => $bookable->title],
            $bookable instanceof Provider => ['type' => 'provider', 'id' => $bookable->id, 'title' => $bookable->display_name],
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function address(?BookingActor $role): array
    {
        $booking = $this->resource;

        if ($booking->kind !== BookingKind::ServiceVisit) {
            return [];
        }

        $shown = $role === BookingActor::Resident || in_array($booking->status, self::ADDRESS_SHOWN_IN, true);

        return [
            'address' => $shown
                ? ['note' => $booking->address_note, 'location' => LocationFields::of($booking->location, true)]
                : null,
            'address_hidden' => ! $shown,
        ];
    }

    /**
     * A step of the timeline: who by their side of the booking, never by name or id.
     *
     * @return array<string, mixed>
     */
    private function step(BookingEvent $event): array
    {
        return [
            'kind' => $event->kind->value,
            'from_status' => $event->from_status?->value,
            'to_status' => $event->to_status->value,
            'by' => $event->actor_role->value,
            'note' => $event->note,
            'old_scheduled_at' => $event->old_scheduled_at?->toIso8601ZuluString(),
            'new_scheduled_at' => $event->new_scheduled_at?->toIso8601ZuluString(),
            'at' => $event->created_at->toIso8601ZuluString(),
        ];
    }
}
