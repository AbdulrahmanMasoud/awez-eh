<?php

declare(strict_types=1);

namespace App\Filament\Resources\UsedItems\Pages;

use App\Domains\Marketplace\Models\UsedItem;
use App\Filament\Resources\UsedItems\UsedItemResource;
use App\Filament\Support\ModerationFields;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

/**
 * Every used item, with a tab per status.
 */
final class ListUsedItems extends ListRecords
{
    #[\Override]
    protected static string $resource = UsedItemResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return ModerationFields::statusTabs(UsedItem::class);
    }
}
