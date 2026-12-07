<?php

declare(strict_types=1);

namespace App\Domains\Places\Notifications;

use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;
use App\Domains\Places\Enums\ClaimStatus;

/**
 * Tells a resident their claim of a place was approved (the place is theirs) or refused, with the
 * reason, in their own language. Kept in the database and pushed (step 3.4).
 */
final class PlaceClaimReviewed extends AppNotification
{
    public function __construct(
        public readonly string $claimId,
        public readonly string $placeId,
        public readonly string $placeName,
        public readonly ClaimStatus $status,
        public readonly ?string $reason,
    ) {}

    #[\Override]
    public function group(): NotificationGroup
    {
        return NotificationGroup::Listings;
    }

    #[\Override]
    public function subjectId(): string
    {
        return $this->placeId;
    }

    #[\Override]
    public function route(): string
    {
        return "/places/{$this->placeId}";
    }

    /**
     * @return array<string, string|null>
     */
    #[\Override]
    protected function content(): array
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
