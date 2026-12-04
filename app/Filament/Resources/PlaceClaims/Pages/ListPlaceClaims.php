<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlaceClaims\Pages;

use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Models\PlaceClaim;
use App\Filament\Resources\PlaceClaims\PlaceClaimResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/**
 * The claims waiting, oldest first, and every claim with its decision.
 */
final class ListPlaceClaims extends ListRecords
{
    public const string WAITING_TAB = 'waiting';

    #[\Override]
    protected static string $resource = PlaceClaimResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            self::WAITING_TAB => Tab::make(__('admin.place_claims.waiting'))
                ->badge(fn (): int => PlaceClaim::query()->where('status', ClaimStatus::Pending)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', ClaimStatus::Pending)),
            'all' => Tab::make(__('admin.place_claims.all')),
        ];
    }

    public function getDefaultActiveTab(): string
    {
        return self::WAITING_TAB;
    }
}
