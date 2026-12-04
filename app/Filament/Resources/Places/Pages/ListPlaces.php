<?php

declare(strict_types=1);

namespace App\Filament\Resources\Places\Pages;

use App\Domains\Places\Models\Place;
use App\Filament\Resources\Places\PlaceResource;
use App\Filament\Support\ModerationFields;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

/**
 * Every place, with a tab per status.
 */
final class ListPlaces extends ListRecords
{
    #[\Override]
    protected static string $resource = PlaceResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return ModerationFields::statusTabs(Place::class);
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('admin.places.create')),
        ];
    }
}
