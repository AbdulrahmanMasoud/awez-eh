<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Services\Models\Trade;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Bookings\BookingResource;
use BackedEnum;
use Brick\Money\Money;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use UnitEnum;

/**
 * المستعجل: every "craftsman in 30 minutes" request, the latest first, with its rounds: who was
 * asked, how far they were and what they answered. The ones still running and the ones nobody
 * took, by trade and by hour of the day, show the owner where and when craftsmen are missing.
 * Read only, for the roles that hold `View:UrgentRequests` (super admins and moderators).
 */
final class UrgentRequests extends Page implements HasTable
{
    use InteractsWithTable;

    public const string LIVE = 'live';

    public const string ACCEPTED = 'accepted';

    public const string UNANSWERED = 'unanswered';

    public const string CANCELLED = 'cancelled';

    private const int HOURS_IN_DAY = 24;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Activity;

    #[\Override]
    protected static ?int $navigationSort = 4;

    #[\Override]
    protected static ?string $slug = 'urgent';

    public static function canAccess(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::URGENT_REQUESTS);
    }

    public static function getNavigationLabel(): string
    {
        return (string) __('admin.urgent.label');
    }

    public function getTitle(): string
    {
        return (string) __('admin.urgent.label');
    }

    public function getSubheading(): string
    {
        return (string) __('admin.urgent.help');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /** Where an urgent request ended, or `live` while it runs. */
    public static function outcomeOf(Booking $booking): string
    {
        return match (true) {
            $booking->bookable_id !== null => self::ACCEPTED,
            $booking->status === BookingStatus::Requested => self::LIVE,
            $booking->status === BookingStatus::CancelledByResident => self::CANCELLED,
            default => self::UNANSWERED,
        };
    }

    public function table(Table $table): Table
    {
        $timezone = Config::string('awez.display_timezone');

        return $table
            ->query(Booking::query()->where('is_urgent', true)->with(['trade', 'resident', 'dispatches.provider'])->withCount('dispatches'))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->groups([Group::make('trade.name_ar')->label(__('admin.urgent.fields.trade'))->collapsible()])
            ->emptyStateHeading(__('admin.urgent.empty'))
            ->columns([
                TextColumn::make('created_at')->label(__('admin.fields.created_at'))->dateTime('Y-m-d H:i', $timezone)->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('trade.name_ar')->label(__('admin.urgent.fields.trade'))->weight('medium'),
                TextColumn::make('resident.name')->label(__('admin.urgent.fields.resident')),
                TextColumn::make('outcome')
                    ->label(__('admin.urgent.fields.outcome'))
                    ->badge()
                    ->state(fn (Booking $record): string => self::outcomeOf($record))
                    ->formatStateUsing(fn (string $state): string => (string) __("admin.urgent.outcomes.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        self::LIVE => 'warning',
                        self::ACCEPTED => 'success',
                        self::UNANSWERED => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('dispatches_count')->label(__('admin.urgent.fields.asked'))->numeric()->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('rounds')
                    ->label(__('admin.urgent.fields.rounds'))
                    ->state(fn (Booking $record): array => $record->dispatches->map(fn (UrgentDispatch $dispatch): string => $this->line($dispatch))->all())
                    ->listWithLineBreaks()
                    ->placeholder(__('admin.urgent.nobody_asked'))
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('outcome')
                    ->label(__('admin.urgent.fields.outcome'))
                    ->options([
                        self::LIVE => __('admin.urgent.outcomes.live'),
                        self::UNANSWERED => __('admin.urgent.outcomes.unanswered'),
                        self::ACCEPTED => __('admin.urgent.outcomes.accepted'),
                        self::CANCELLED => __('admin.urgent.outcomes.cancelled'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        self::LIVE => $query->whereNull('bookable_id')->where('status', BookingStatus::Requested),
                        self::UNANSWERED => $query->whereNull('bookable_id')->where('status', BookingStatus::Declined),
                        self::ACCEPTED => $query->whereNotNull('bookable_id'),
                        self::CANCELLED => $query->whereNull('bookable_id')->where('status', BookingStatus::CancelledByResident),
                        default => $query,
                    }),
                SelectFilter::make('trade_id')
                    ->label(__('admin.urgent.fields.trade'))
                    ->options(fn (): array => Trade::query()->orderBy('sort_order')->orderBy('id')->pluck('name_ar', 'id')->all()),
                SelectFilter::make('hour')
                    ->label(__('admin.urgent.fields.hour'))
                    ->options(fn (): array => array_map(fn (int $hour): string => sprintf('%02d:00', $hour), range(0, self::HOURS_IN_DAY - 1)))
                    // The hour of the day it was made in, on Cairo's clock.
                    ->query(fn (Builder $query, array $data): Builder => is_numeric($data['value'] ?? null)
                        ? $query->whereRaw("extract(hour from created_at at time zone 'UTC' at time zone ?) = ?", [$timezone, (int) $data['value']])
                        : $query),
            ])
            // Once a craftsman is chosen it is a booking like any other, with its own page.
            ->recordUrl(fn (Booking $record): ?string => $record->bookable_id !== null && BookingResource::canView($record)
                ? BookingResource::getUrl('view', ['record' => $record])
                : null);
    }

    /** "ج1 · الأسطى حسن · 300 م · عرض: 25 د، 300 ج": one craftsman asked, on one line. */
    private function line(UrgentDispatch $dispatch): string
    {
        $price = $dispatch->price;
        $answer = match (true) {
            $dispatch->answer === null => (string) __('admin.urgent.waiting'),
            $dispatch->isOffer() => (string) __('admin.urgent.offer', [
                'minutes' => $dispatch->eta_minutes,
                'price' => $price instanceof Money ? (string) $price->getAmount() : (string) __('admin.urgent.after_inspection'),
            ]),
            default => $dispatch->answer->label(),
        };

        return implode(' · ', [
            (string) __('admin.urgent.round', ['round' => $dispatch->round]),
            $dispatch->provider->display_name ?? '—',
            (string) __('admin.urgent.meters', ['meters' => $dispatch->distance_m]),
            $answer.($dispatch->accepted_at !== null ? ' ✓' : ''),
        ]);
    }
}
