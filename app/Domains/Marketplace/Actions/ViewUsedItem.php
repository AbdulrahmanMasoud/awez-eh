<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Marketplace\Support\UsedItemRelations;
use App\Domains\Moderation\Actions\CountContentView;

/**
 * Someone opens a used item: a view is counted by the rule every kind shares (CountContentView),
 * then the item is read again with what the API shows.
 */
final readonly class ViewUsedItem
{
    public function __construct(private CountContentView $countContentView) {}

    public function handle(UsedItem $item, ?User $viewer, string $ip): UsedItem
    {
        $this->countContentView->handle($item, $viewer, $ip);

        return $item->refresh()->load(UsedItemRelations::SHOWN);
    }
}
