<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Services\Models\Provider;

/**
 * A moderator publishes a profile waiting for review.
 */
final readonly class ApproveProvider
{
    public function __construct(private ChangeProviderStatus $changeProviderStatus) {}

    public function handle(Provider $provider, User $moderator): Provider
    {
        return $this->changeProviderStatus->handle($provider, ContentAction::Approve, $moderator);
    }
}
