<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Exceptions\PhoneRequired;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Moderation\Support\ContentLog;
use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Exceptions\ClaimExists;
use App\Domains\Places\Exceptions\PlaceAlreadyOwned;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceClaim;
use App\Domains\Places\Support\PlaceLog;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Filesystem;
use Throwable;

/**
 * A resident says a place with no owner is theirs, with a note and proof: photos of the shop's
 * sign with them, or of its commercial register. The proof is cleaned like any photo (no
 * location, no camera data) and kept on the private disk only: no size is made and no URL exists;
 * the admins who decide claims open it through a signed link (DECISIONS 130). One claim per
 * place and account may wait at a time. Needs a confirmed phone number.
 */
final readonly class ClaimPlace
{
    public function __construct(
        private AddImage $addImage,
        private Filesystem $filesystem,
    ) {}

    /**
     * @param  list<string>  $proof  Paths of the uploaded images.
     */
    public function handle(Place $place, User $claimant, string $note, array $proof): PlaceClaim
    {
        if ($claimant->needsPhone()) {
            throw new PhoneRequired;
        }

        return DB::transaction(function () use ($place, $claimant, $note, $proof): PlaceClaim {
            $locked = Place::query()->whereKey($place->id)->lockForUpdate()->sole();

            if ($locked->hasOwner()) {
                throw new PlaceAlreadyOwned;
            }

            if ($locked->claims()->whereBelongsTo($claimant)->where('status', ClaimStatus::Pending)->exists()) {
                throw new ClaimExists;
            }

            $claim = new PlaceClaim(['note' => $note]);
            $claim->forceFill(['place_id' => $locked->id, 'user_id' => $claimant->id])->save();

            $this->store($claim, $proof);

            activity(ContentLog::NAME)
                ->performedOn($locked)
                ->causedBy($claimant)
                ->event(PlaceLog::CLAIM_REQUESTED)
                ->withProperties(['claim' => $claim->id])
                ->log(PlaceLog::CLAIM_REQUESTED);

            return $claim->refresh();
        });
    }

    /**
     * All of the images or none: when one cannot be read, the files already stored for this
     * claim are removed, since the rollback takes only their rows.
     *
     * @param  list<string>  $proof
     */
    private function store(PlaceClaim $claim, array $proof): void
    {
        $stored = [];

        try {
            foreach ($proof as $path) {
                $stored[] = $this->addImage->handle($claim, PlaceClaim::PROOF, $path);
            }
        } catch (Throwable $exception) {
            foreach ($stored as $media) {
                $this->filesystem->removeAllFiles($media);
            }

            throw $exception;
        }
    }
}
