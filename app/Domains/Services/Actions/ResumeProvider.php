<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Services\Models\Provider;

/**
 * The craftsman brings a paused profile back: at once, or through review when they edited it meanwhile.
 */
final readonly class ResumeProvider
{
    public function __construct(private ChangeProviderStatus $changeProviderStatus) {}

    public function handle(Provider $provider, User $owner): Provider
    {
        return $this->changeProviderStatus->handle($provider, ContentAction::Resume, $owner);
    }
}
