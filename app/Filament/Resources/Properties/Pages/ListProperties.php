<?php

declare(strict_types=1);

namespace App\Filament\Resources\Properties\Pages;

use App\Domains\RealEstate\Models\Property;
use App\Filament\Resources\Properties\PropertyResource;
use App\Filament\Support\ModerationFields;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

/**
 * Every property, with a tab per status and its count.
 */
final class ListProperties extends ListRecords
{
    #[\Override]
    protected static string $resource = PropertyResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return ModerationFields::statusTabs(Property::class);
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('admin.properties.create_brokered')),
        ];
    }
}
