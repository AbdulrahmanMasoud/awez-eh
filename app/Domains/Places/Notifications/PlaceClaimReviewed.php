<?php

declare(strict_types=1);

namespace App\Domains\Places\Notifications;

use App\Domains\Places\Enums\ClaimStatus;
use Illuminate\Notifications\Notification;

/**
 * Tells a resident their claim of a place was approved (the place is theirs) or refused, with the
 * reason, in their own language. Database only; push comes in step 3.4.
 */
final class PlaceClaimReviewed extends Notification
{
    public function __construct(
        public readonly string $claimId,
        public readonly string $placeId,
        public readonly string $placeName,
        public readonly ClaimStatus $status,
        public readonly ?string $reason,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => "place_claim_{$this->status->value}",
            'place_claim_id' => $this->claimId,
            'place_id' => $this->placeId,
            'title' => (string) __("places.claim_notifications.{$this->status->value}.title"),
            'body' => (string) __("places.claim_notifications.{$this->status->value}.body", ['title' => $this->placeName]),
            'reason' => $this->reason,
        ];
    }
}
