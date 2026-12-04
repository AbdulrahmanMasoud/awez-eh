<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Services\Models\Provider;

/**
 * The craftsman hides their published profile for a while.
 */
final readonly class PauseProvider
{
    public function __construct(private ChangeProviderStatus $changeProviderStatus) {}

    public function handle(Provider $provider, User $owner): Provider
    {
        return $this->changeProviderStatus->handle($provider, ContentAction::Pause, $owner);
    }
}
