<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Services\Models\Provider;

/**
 * The craftsman sends their profile to review: a draft, or a rejected one they changed since.
 */
final readonly class SubmitProvider
{
    public function __construct(private ChangeProviderStatus $changeProviderStatus) {}

    public function handle(Provider $provider, User $owner): Provider
    {
        return $this->changeProviderStatus->handle($provider, ContentAction::Submit, $owner);
    }
}
