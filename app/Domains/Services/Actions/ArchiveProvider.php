<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Services\Models\Provider;

/**
 * The craftsman closes their profile. It is not reopened through the API (DECISIONS 120).
 */
final readonly class ArchiveProvider
{
    public function __construct(private ChangeProviderStatus $changeProviderStatus) {}

    public function handle(Provider $provider, User $owner): Provider
    {
        return $this->changeProviderStatus->handle($provider, ContentAction::Archive, $owner);
    }
}
