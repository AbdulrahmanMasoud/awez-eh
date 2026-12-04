<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Services\Models\Provider;

/**
 * A moderator takes a published profile down, with the reason the craftsman reads.
 */
final readonly class TakeDownProvider
{
    public function __construct(private ChangeProviderStatus $changeProviderStatus) {}

    public function handle(Provider $provider, User $moderator, string $reason): Provider
    {
        return $this->changeProviderStatus->handle($provider, ContentAction::TakeDown, $moderator, $reason);
    }
}
