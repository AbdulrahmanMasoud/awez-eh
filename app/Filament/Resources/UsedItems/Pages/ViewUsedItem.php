<?php

declare(strict_types=1);

namespace App\Filament\Resources\UsedItems\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Actions\ApproveUsedItem;
use App\Domains\Marketplace\Actions\RejectUsedItem;
use App\Domains\Marketplace\Actions\TakeDownUsedItem;
use App\Domains\Marketplace\Enums\UsedItemRejectionReason;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Support\ReasonList;
use App\Filament\Resources\Concerns\ModeratesRecord;
use App\Filament\Resources\UsedItems\UsedItemResource;
use Filament\Resources\Pages\ViewRecord;
use LogicException;

/**
 * A used item's page: the moves the status machine allows a moderator now (approve, reject, take
 * down), with the marketplace's own reject reasons, and "show number" for the seller.
 */
final class ViewUsedItem extends ViewRecord
{
    use ModeratesRecord;

    #[\Override]
    protected static string $resource = UsedItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->revealOwnerPhoneAction(),
            ...$this->moderationActions(),
        ];
    }

    protected function rejectionReasons(): ReasonList
    {
        return UsedItemRejectionReason::list();
    }

    protected function approveContent(User $admin): void
    {
        resolve(ApproveUsedItem::class)->handle($this->item(), $admin);
    }

    protected function rejectContent(User $admin, string $reason): void
    {
        resolve(RejectUsedItem::class)->handle($this->item(), $admin, $reason);
    }

    protected function takeDownContent(User $admin, string $reason): void
    {
        resolve(TakeDownUsedItem::class)->handle($this->item(), $admin, $reason);
    }

    private function item(): UsedItem
    {
        $record = $this->getRecord();

        return $record instanceof UsedItem ? $record : throw new LogicException('This page shows used items.');
    }
}
