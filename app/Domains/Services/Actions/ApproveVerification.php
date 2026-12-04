<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Services\Enums\VerificationAction;
use App\Domains\Services\Models\Provider;

/**
 * A moderator checked the ID: the craftsman gets the verified badge.
 */
final readonly class ApproveVerification
{
    public function __construct(private DecideVerification $decideVerification) {}

    public function handle(Provider $provider, User $moderator): Provider
    {
        return $this->decideVerification->handle($provider, VerificationAction::Approve, $moderator);
    }
}
