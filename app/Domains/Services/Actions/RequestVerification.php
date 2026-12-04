<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Media\Models\Media;
use App\Domains\Moderation\Exceptions\NotEditable;
use App\Domains\Moderation\Support\ContentLog;
use App\Domains\Moderation\Support\ContentStatusMachine;
use App\Domains\Services\Enums\VerificationAction;
use App\Domains\Services\Exceptions\VerificationNotAllowed;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Support\VerificationFlow;
use App\Domains\Services\Support\VerificationLog;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Filesystem;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;
use Throwable;

/**
 * A craftsman asks for the verified badge with the two sides of their national ID and, if they
 * wish, a photo of themselves holding it. The images are cleaned like any photo (no location, no
 * camera data) and kept on the private disk only: no size is made, no URL exists, and an admin
 * opens them through a signed link. A request refused before may be sent again; its old images go.
 */
final readonly class RequestVerification
{
    public const string FRONT = 'front';

    public const string BACK = 'back';

    public const string HOLDING = 'holding';

    public function __construct(
        private AddImage $addImage,
        private Filesystem $filesystem,
        private VerificationFlow $flow,
        private ContentStatusMachine $machine,
    ) {}

    /**
     * @param  array<string, string>  $images  Paths of the uploaded files by what they show: `front`, `back` and optionally `holding`.
     */
    public function handle(Provider $provider, User $owner, array $images): Provider
    {
        DB::transaction(function () use ($provider, $owner, $images): void {
            $locked = Provider::query()->whereKey($provider->id)->lockForUpdate()->sole();

            if ($this->machine->isTerminal($locked->status)) {
                throw new NotEditable;
            }

            $to = $this->flow->next($locked->verification, VerificationAction::Request)
                ?? throw new VerificationNotAllowed($locked->verification);

            $old = $locked->getMedia(Provider::VERIFICATION_DOCUMENTS);

            $this->store($locked, $images);

            // The images of a request refused before: their rows go now, their files once the
            // transaction commits, so a rollback never leaves a row without its file.
            Media::query()->whereKey($old->modelKeys())->delete();
            DB::afterCommit(function () use ($old): void {
                $old->each(fn (SpatieMedia $media) => $this->filesystem->removeAllFiles($media));
            });
            $locked->unsetRelation('media');

            $from = $locked->verification;

            $locked->forceFill([
                'verification' => $to,
                'verified_at' => null,
                'verification_requested_at' => Date::now(),
                'verification_decided_at' => null,
                'verification_decided_by' => null,
                'verification_rejection_reason' => null,
            ])->save();

            activity(ContentLog::NAME)
                ->performedOn($locked)
                ->causedBy($owner)
                ->event(VerificationLog::REQUESTED)
                ->withChanges(['old' => ['verification' => $from->value], 'attributes' => ['verification' => $to->value]])
                ->log(VerificationLog::REQUESTED);
        });

        return $provider->refresh();
    }

    /**
     * All of the images or none: when one cannot be read, the files already stored for this
     * request are removed, since the rollback takes only their rows. No image of an ID is left
     * on the disk without a row that leads to its deletion.
     *
     * @param  array<string, string>  $images
     */
    private function store(Provider $provider, array $images): void
    {
        $stored = [];

        try {
            foreach ($images as $shows => $path) {
                $media = $this->addImage->handle($provider, Provider::VERIFICATION_DOCUMENTS, $path);
                $stored[] = $media;
                $media->setCustomProperty(Media::SHOWS, $shows)->save();
            }
        } catch (Throwable $exception) {
            foreach ($stored as $media) {
                $this->filesystem->removeAllFiles($media);
            }

            throw $exception;
        }
    }
}
