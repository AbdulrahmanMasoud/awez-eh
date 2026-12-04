<?php

declare(strict_types=1);

namespace App\Domains\Places\Listeners;

use App\Domains\Places\Events\PlaceClaimDecided;
use App\Domains\Places\Models\PlaceClaim;
use App\Domains\Places\Notifications\PlaceClaimReviewed;

/**
 * A resident hears of the decision on their claim of a place.
 */
final class NotifyClaimantOfDecision
{
    public function handle(PlaceClaimDecided $event): void
    {
        $claim = PlaceClaim::query()->with(['user', 'place'])->find($event->claimId);

        if (! $claim instanceof PlaceClaim) {
            return;
        }

        $claim->user?->notify(new PlaceClaimReviewed(
            $claim->id,
            $claim->place_id,
            $claim->place->name ?? '',
            $event->status,
            $event->reason,
        ));
    }
}
