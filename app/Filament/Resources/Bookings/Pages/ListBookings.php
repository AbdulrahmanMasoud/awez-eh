<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bookings\Pages;

use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Filament\Resources\Bookings\BookingResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every booking, with the sales team's two queues: brokered viewings still waiting for the
 * platform's answer, and confirmed viewings a day past their time whose outcome nobody said.
 */
final class ListBookings extends ListRecords
{
    public const string BROKERED_WAITING_TAB = 'brokered_waiting';

    public const string NEEDS_OUTCOME_TAB = 'needs_outcome';

    #[\Override]
    protected static string $resource = BookingResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('admin.bookings.tabs.all')),
            self::BROKERED_WAITING_TAB => Tab::make(__('admin.bookings.tabs.brokered_waiting'))
                ->badge(fn (): int => BookingResource::brokered(Booking::query())->where('status', BookingStatus::Requested)->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => BookingResource::brokered($query)->where('status', BookingStatus::Requested)),
            self::NEEDS_OUTCOME_TAB => Tab::make(__('admin.bookings.tabs.needs_outcome'))
                ->badge(fn (): int => BookingResource::getEloquentQuery()->whereNotNull('outcome_due_at')->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('outcome_due_at')),
        ];
    }
}
