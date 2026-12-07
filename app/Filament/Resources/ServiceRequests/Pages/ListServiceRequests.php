<?php

declare(strict_types=1);

namespace App\Filament\Resources\ServiceRequests\Pages;

use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Models\ServiceRequest;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every request, with a tab of the open ones and one of the open real-estate requests: the
 * sales team's commission opportunities, which they filter by district and answer as the
 * platform.
 */
final class ListServiceRequests extends ListRecords
{
    public const string OPEN_TAB = 'open';

    public const string REAL_ESTATE_TAB = 'real_estate';

    #[\Override]
    protected static string $resource = ServiceRequestResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('admin.requests.tabs.all')),
            self::OPEN_TAB => Tab::make(__('admin.requests.tabs.open'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $this->open($query)),
            self::REAL_ESTATE_TAB => Tab::make(__('admin.requests.tabs.real_estate'))
                ->badge(fn (): int => ServiceRequest::query()->open()->where('area', RequestArea::RealEstate)->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $this->open($query)->where('area', RequestArea::RealEstate)),
        ];
    }

    /**
     * @param  Builder<covariant ServiceRequest>  $query
     * @return Builder<covariant ServiceRequest>
     */
    private function open(Builder $query): Builder
    {
        return $query->where('status', 'open')->where('expires_at', '>', now());
    }
}
