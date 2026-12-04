<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Actions\ChangeContentStatus;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Services\Events\ProviderApproved;
use App\Domains\Services\Events\ProviderArchived;
use App\Domains\Services\Events\ProviderPaused;
use App\Domains\Services\Events\ProviderRejected;
use App\Domains\Services\Events\ProviderResumed;
use App\Domains\Services\Events\ProviderSubmitted;
use App\Domains\Services\Events\ProviderTakenDown;
use App\Domains\Services\Models\Provider;

/**
 * Moves a craftsman's profile as ContentStatusMachine allows, through the transition every
 * moderated kind shares (ChangeContentStatus), with this domain's own event per action. A profile
 * is neither sold nor rented, so those two actions have no event: the machine refuses them first.
 */
final readonly class ChangeProviderStatus
{
    private const array EVENTS = [
        ContentAction::Submit->value => ProviderSubmitted::class,
        ContentAction::Approve->value => ProviderApproved::class,
        ContentAction::Reject->value => ProviderRejected::class,
        ContentAction::TakeDown->value => ProviderTakenDown::class,
        ContentAction::Pause->value => ProviderPaused::class,
        ContentAction::Resume->value => ProviderResumed::class,
        ContentAction::Archive->value => ProviderArchived::class,
    ];

    public function __construct(private ChangeContentStatus $changeContentStatus) {}

    public function handle(Provider $provider, ContentAction $action, User $by, ?string $reason = null): Provider
    {
        $this->changeContentStatus->handle($provider, $action, $by, $reason, self::EVENTS);

        return $provider;
    }
}
