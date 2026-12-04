<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Support\AdminLog;
use App\Domains\Moderation\Contracts\DeletesDecidedDocuments;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Support\VerificationLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;

/**
 * Deletes the ID images of verification requests decided long enough ago (30 days,
 * `awez.services.verification.documents_kept_days`), rows and files. The decision itself stays on
 * the profile and in the activity log, where one more entry says the images are gone. A request
 * still waiting keeps its images. Running it again finds nothing left to delete (invariant 7).
 */
final readonly class DeleteVerificationDocuments implements DeletesDecidedDocuments
{
    private const int CHUNK = 100;

    /**
     * @return int How many requests had their images deleted.
     */
    public function handle(): int
    {
        $deleted = 0;
        $before = Date::now()->subDays(Config::integer('awez.services.verification.documents_kept_days'));

        Provider::query()
            ->whereIn('verification', [ProviderVerification::Verified, ProviderVerification::Rejected])
            ->where('verification_decided_at', '<=', $before)
            ->whereHas('media', fn (Builder $media) => $media->where('collection_name', Provider::VERIFICATION_DOCUMENTS))
            ->chunkById(self::CHUNK, function ($providers) use (&$deleted): void {
                foreach ($providers as $provider) {
                    // Medialibrary deletes each row with its file.
                    $provider->clearMediaCollection(Provider::VERIFICATION_DOCUMENTS);
                    // The system's own act: no admin is its cause, whoever happens to be signed in.
                    activity(AdminLog::NAME)
                        ->performedOn($provider)
                        ->byAnonymous()
                        ->event(VerificationLog::DOCUMENTS_DELETED)
                        ->log(VerificationLog::DOCUMENTS_DELETED);
                    $deleted++;
                }
            });

        return $deleted;
    }
}
