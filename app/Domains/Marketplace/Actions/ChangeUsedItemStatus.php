<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Events\UsedItemApproved;
use App\Domains\Marketplace\Events\UsedItemArchived;
use App\Domains\Marketplace\Events\UsedItemPaused;
use App\Domains\Marketplace\Events\UsedItemRejected;
use App\Domains\Marketplace\Events\UsedItemResumed;
use App\Domains\Marketplace\Events\UsedItemSold;
use App\Domains\Marketplace\Events\UsedItemSubmitted;
use App\Domains\Marketplace\Events\UsedItemTakenDown;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Actions\ChangeContentStatus;
use App\Domains\Moderation\Enums\ContentAction;

/**
 * Moves a used item as ContentStatusMachine allows, through the transition every moderated kind
 * shares (ChangeContentStatus), with the marketplace's own event per action. An item is sold,
 * never rented: no Action and no route asks for `mark_rented`, so no event is named for it. The
 * named Actions (SubmitUsedItem, ApproveUsedItem, ...) call it; who may act is the caller's policy check.
 */
final readonly class ChangeUsedItemStatus
{
    private const array EVENTS = [
        ContentAction::Submit->value => UsedItemSubmitted::class,
        ContentAction::Approve->value => UsedItemApproved::class,
        ContentAction::Reject->value => UsedItemRejected::class,
        ContentAction::TakeDown->value => UsedItemTakenDown::class,
        ContentAction::Pause->value => UsedItemPaused::class,
        ContentAction::Resume->value => UsedItemResumed::class,
        ContentAction::MarkSold->value => UsedItemSold::class,
        ContentAction::Archive->value => UsedItemArchived::class,
    ];

    public function __construct(private ChangeContentStatus $changeContentStatus) {}

    public function handle(UsedItem $item, ContentAction $action, User $by, ?string $reason = null): UsedItem
    {
        $this->changeContentStatus->handle($item, $action, $by, $reason, self::EVENTS);

        return $item;
    }
}
