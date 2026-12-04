<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Support\AdminLog;
use App\Domains\Moderation\Contracts\DeletesDecidedDocuments;
use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Models\PlaceClaim;
use App\Domains\Places\Support\PlaceLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;

/**
 * Deletes the proof of claims decided long enough ago (30 days, `awez.places.claims.proof_kept_days`),
 * rows and files. The decision itself stays on the claim and in the activity log, where one more
 * entry says the images are gone. A claim still waiting keeps its proof. Running it again finds
 * nothing left to delete (invariant 7).
 */
final readonly class DeleteClaimProofs implements DeletesDecidedDocuments
{
    private const int CHUNK = 100;

    /**
     * @return int How many claims had their proof deleted.
     */
    public function handle(): int
    {
        $deleted = 0;
        $before = Date::now()->subDays(Config::integer('awez.places.claims.proof_kept_days'));

        PlaceClaim::query()
            ->whereIn('status', [ClaimStatus::Approved, ClaimStatus::Rejected])
            ->where('decided_at', '<=', $before)
            ->whereHas('media', fn (Builder $media) => $media->where('collection_name', PlaceClaim::PROOF))
            ->chunkById(self::CHUNK, function ($claims) use (&$deleted): void {
                foreach ($claims as $claim) {
                    // Medialibrary deletes each row with its file.
                    $claim->clearMediaCollection(PlaceClaim::PROOF);

                    // The system's own act: no admin is its cause, whoever happens to be signed in.
                    activity(AdminLog::NAME)
                        ->performedOn($claim)
                        ->byAnonymous()
                        ->event(PlaceLog::CLAIM_PROOF_DELETED)
                        ->log(PlaceLog::CLAIM_PROOF_DELETED);

                    $deleted++;
                }
            });

        return $deleted;
    }
}
