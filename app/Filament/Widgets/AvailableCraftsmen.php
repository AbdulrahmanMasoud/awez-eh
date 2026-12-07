<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Services\Models\Trade;
use App\Filament\Pages\UrgentRequests;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * The craftsmen available for urgent jobs right now, by trade, the best covered first: a trade
 * with nobody is where an urgent request would fail. For the admins who read المستعجل.
 */
final class AvailableCraftsmen extends TableWidget
{
    private const int ROWS = 5;

    #[\Override]
    protected static ?int $sort = 4;

    public static function canView(): bool
    {
        return UrgentRequests::canAccess();
    }

    /**
     * The active trades, each with how many of its published craftsmen are available now.
     *
     * @return Builder<Trade>
     */
    public static function byTrade(): Builder
    {
        $freshSince = now()->subHours(resolve(UrgentSettings::class)->availability_hours);

        return Trade::query()
            ->where('is_active', true)
            ->withCount(['providers as available_now' => fn (Builder $providers) => $providers
                ->where('providers.status', ContentStatus::Published)
                ->where('providers.is_available', true)
                ->where('providers.available_since', '>', $freshSince)]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('admin.urgent.available.heading'))
            ->description(__('admin.urgent.available.help'))
            ->query(self::byTrade())
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('available_now')->orderBy('sort_order')->orderBy('id'))
            ->paginated([self::ROWS])
            ->columns([
                TextColumn::make('name_ar')->label(__('admin.urgent.fields.trade'))->weight('medium'),
                TextColumn::make('available_now')
                    ->label(__('admin.urgent.available.count'))
                    ->badge()
                    ->color(fn (mixed $state): string => is_numeric($state) && (int) $state > 0 ? 'success' : 'danger')
                    ->extraAttributes(['dir' => 'ltr']),
            ]);
    }
}
