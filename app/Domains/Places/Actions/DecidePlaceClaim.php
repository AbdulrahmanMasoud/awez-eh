<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Places\Enums\ClaimRejectionReason;
use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Events\PlaceClaimDecided;
use App\Domains\Places\Exceptions\ClaimAlreadyDecided;
use App\Domains\Places\Exceptions\PlaceAlreadyOwned;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceClaim;
use App\Domains\Places\Support\PlaceLog;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * A moderator's decision on a claim, under row locks, with the admin log's entry on the place
 * (who, when, the reason) and the event after commit. Approving gives the place its owner, and
 * refuses the other claims waiting on the same place, each told in their own language.
 * ApprovePlaceClaim and RejectPlaceClaim call it; who may decide is the caller's policy check.
 */
final readonly class DecidePlaceClaim
{
    public function handle(PlaceClaim $claim, ClaimStatus $decision, User $moderator, ?string $reason = null): PlaceClaim
    {
        $reason = $reason === null || trim($reason) === '' ? null : trim($reason);

        if ($decision === ClaimStatus::Rejected && $reason === null) {
            throw new ReasonRequired;
        }

        DB::transaction(function () use ($claim, $decision, $moderator, $reason): void {
            $place = Place::query()->whereKey($claim->place_id)->lockForUpdate()->sole();
            $locked = PlaceClaim::query()->whereKey($claim->id)->lockForUpdate()->sole();

            if (! $locked->isPending()) {
                throw new ClaimAlreadyDecided;
            }

            if ($decision === ClaimStatus::Approved) {
                $this->giveTo($place, $locked);
            }

            $this->decide($locked, $place, $decision, $moderator, $reason);

            if ($decision === ClaimStatus::Approved) {
                $this->refuseOthers($place, $locked, $moderator);
            }
        });

        return $claim->refresh();
    }

    private function giveTo(Place $place, PlaceClaim $claim): void
    {
        if ($place->hasOwner()) {
            throw new PlaceAlreadyOwned;
        }

        $place->forceFill(['user_id' => $claim->user_id])->save();
    }

    private function decide(PlaceClaim $claim, Place $place, ClaimStatus $decision, User $moderator, ?string $reason): void
    {
        $claim->forceFill([
            'status' => $decision,
            'decided_by' => $moderator->id,
            'decided_at' => Date::now(),
            'rejection_reason' => $reason,
        ])->save();

        AdminLog::record(
            $decision === ClaimStatus::Approved ? PlaceLog::CLAIM_APPROVED : PlaceLog::CLAIM_REJECTED,
            $place,
            $moderator,
            $reason,
            ['claim' => ClaimStatus::Pending->value],
            ['claim' => $decision->value],
        );

        event(new PlaceClaimDecided($claim->id, $decision, $reason));
    }

    /**
     * The place has its owner now: nobody else's claim of it can be approved.
     */
    private function refuseOthers(Place $place, PlaceClaim $approved, User $moderator): void
    {
        $others = $place->claims()->whereKeyNot($approved->id)->where('status', ClaimStatus::Pending)->with('user')->lockForUpdate()->get();

        foreach ($others as $other) {
            $locale = $other->user?->preferredLocale() ?? Config::string('app.locale');

            $this->decide($other, $place, ClaimStatus::Rejected, $moderator, ClaimRejectionReason::claimedByAnother($locale));
        }
    }
}
