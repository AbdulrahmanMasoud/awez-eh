<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Services\Models\Provider;

/**
 * A moderator refuses a profile waiting for review, with the reason the craftsman reads.
 */
final readonly class RejectProvider
{
    public function __construct(private ChangeProviderStatus $changeProviderStatus) {}

    public function handle(Provider $provider, User $moderator, string $reason): Provider
    {
        return $this->changeProviderStatus->handle($provider, ContentAction::Reject, $moderator, $reason);
    }
}
