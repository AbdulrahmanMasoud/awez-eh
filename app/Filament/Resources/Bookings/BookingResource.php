<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bookings;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingEventKind;
use App\Domains\Bookings\Enums\BookingKind;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\BookingEvent;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Filament\Resources\Bookings\Pages\ViewBooking;
use App\Support\AdminNumbers;
use BackedEnum;
use Brick\Money\Money;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use UnitEnum;

/**
 * الحجوزات والمعاينات under النشاط: every viewing and visit, with its timeline. Residents and
 * advertisers run their own bookings in the app; the panel reads them. The exception is the
 * viewing of a property the platform brokers, which has no counterpart: the sales team answers
 * and ends it here, as the platform. The sales team sees those viewings only.
 *
 * Where a craftsman is to come is the resident's home: the panel does not show it.
 */
final class BookingResource extends Resource
{
    #[\Override]
    protected static ?string $model = Booking::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Activity;

    #[\Override]
    protected static ?int $navigationSort = 2;

    #[\Override]
    protected static ?string $slug = 'bookings';

    public static function getModelLabel(): string
    {
        return (string) __('admin.bookings.label');
    }

    public static function getPluralModelLabel(): string
    {
        return (string) __('admin.bookings.plural');
    }

    /**
     * The sales team's view: brokered viewings only, unless the admin may list every booking.
     *
     * @return Builder<Booking>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = Booking::query();

        return self::seesEveryBooking() ? $query : $query->where('kind', BookingKind::PropertyViewing)->whereNull('counterpart_id');
    }

    public static function seesEveryBooking(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::for('ViewAny', 'Booking'));
    }

    /**
     * Viewings the platform runs: of a property, with no counterpart.
     *
     * @param  Builder<covariant Booking>  $query
     * @return Builder<covariant Booking>
     */
    public static function brokered(Builder $query): Builder
    {
        return $query->where('kind', BookingKind::PropertyViewing)->whereNull('counterpart_id');
    }

    public static function table(Table $table): Table
    {
        $timezone = Config::string('awez.display_timezone');

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['bookable', 'resident', 'counterpart']))
            ->columns([
                TextColumn::make('subject')->label(__('admin.bookings.fields.subject'))
                    ->state(fn (Booking $record): ?string => self::subject($record))->wrap(),
                TextColumn::make('kind')->label(__('admin.bookings.fields.kind'))->badge()->color('info')
                    ->formatStateUsing(fn (BookingKind $state): string => $state->label()),
                TextColumn::make('status')->label(__('admin.bookings.fields.status'))->badge()
                    ->formatStateUsing(fn (BookingStatus $state): string => $state->label())
                    ->color(fn (BookingStatus $state): string => self::statusColor($state)),
                TextColumn::make('scheduled_at')->label(__('admin.bookings.fields.scheduled_at'))->dateTime(timezone: $timezone)->extraAttributes(['dir' => 'ltr'])->sortable(),
                TextColumn::make('resident.name')->label(__('admin.bookings.fields.resident')),
                TextColumn::make('counterpart.name')->label(__('admin.bookings.fields.counterpart'))->placeholder(__('admin.bookings.platform')),
                IconColumn::make('brokered')->label(__('admin.bookings.fields.brokered'))->boolean()
                    ->state(fn (Booking $record): bool => $record->isBrokeredViewing()),
                // Newest first by id: UUID v7 keys are time-ordered (DECISIONS 53).
                TextColumn::make('created_at')->label(__('admin.fields.created_at'))->since()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('id', $direction === 'asc' ? 'asc' : 'desc')),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('kind')->label(__('admin.bookings.fields.kind'))->options(self::options(BookingKind::cases()))
                    ->visible(fn (): bool => self::seesEveryBooking()),
                SelectFilter::make('status')->label(__('admin.bookings.fields.status'))->options(self::options(BookingStatus::cases())),
                TernaryFilter::make('brokered')->label(__('admin.bookings.fields.brokered'))
                    ->visible(fn (): bool => self::seesEveryBooking())
                    ->queries(
                        true: fn (Builder $query): Builder => self::brokered($query),
                        false: fn (Builder $query): Builder => $query->where(fn (Builder $other): Builder => $other->where('kind', '!=', BookingKind::PropertyViewing)->orWhereNotNull('counterpart_id')),
                    ),
                // Days are Cairo's: a booking at 1:00 in Cairo belongs to that day, not the one before.
                Filter::make('scheduled_at')
                    ->schema([
                        DatePicker::make('from')->label(__('admin.bookings.fields.from')),
                        DatePicker::make('until')->label(__('admin.bookings.fields.until')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, mixed $from): Builder => is_string($from) ? $query->where('scheduled_at', '>=', Date::parse($from, $timezone)->startOfDay()->utc()) : $query)
                        ->when($data['until'] ?? null, fn (Builder $query, mixed $until): Builder => is_string($until) ? $query->where('scheduled_at', '<=', Date::parse($until, $timezone)->endOfDay()->utc()) : $query)),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $timezone = Config::string('awez.display_timezone');

        return $schema->components([
            Section::make(__('admin.bookings.sections.booking'))->columns(3)->schema([
                TextEntry::make('subject')->label(__('admin.bookings.fields.subject'))
                    ->state(fn (Booking $record): ?string => self::subject($record)),
                TextEntry::make('kind')->label(__('admin.bookings.fields.kind'))->badge()->color('info')
                    ->formatStateUsing(fn (BookingKind $state): string => $state->label()),
                TextEntry::make('status')->label(__('admin.bookings.fields.status'))->badge()
                    ->formatStateUsing(fn (BookingStatus $state): string => $state->label())
                    ->color(fn (BookingStatus $state): string => self::statusColor($state)),
                TextEntry::make('scheduled_at')->label(__('admin.bookings.fields.scheduled_at'))->dateTime(timezone: $timezone)->extraAttributes(['dir' => 'ltr']),
                TextEntry::make('created_at')->label(__('admin.fields.created_at'))->dateTime(timezone: $timezone)->extraAttributes(['dir' => 'ltr']),
                IconEntry::make('brokered')->label(__('admin.bookings.fields.brokered'))->boolean()
                    ->state(fn (Booking $record): bool => $record->isBrokeredViewing()),
                TextEntry::make('outcome_due_at')->label(__('admin.bookings.fields.outcome_due'))->since()->color('warning')
                    ->visible(fn (Booking $record): bool => $record->outcome_due_at !== null),
                TextEntry::make('estimated_price')->label(__('admin.bookings.fields.estimated_price'))
                    ->state(fn (Booking $record): ?string => $record->estimated_price instanceof Money ? $record->estimated_price->formatToLocale(AdminNumbers::localeFor(app()->getLocale())) : null)
                    // Money reads left to right inside Arabic text.
                    ->extraAttributes(['dir' => 'ltr'])
                    ->visible(fn (Booking $record): bool => $record->kind === BookingKind::ServiceVisit)
                    ->placeholder('—'),
                TextEntry::make('note')->label(__('admin.bookings.fields.note'))->placeholder('—')->columnSpanFull(),
            ]),
            Section::make(__('admin.bookings.sections.parties'))->columns(3)
                ->description(fn (Booking $record): ?string => $record->kind === BookingKind::ServiceVisit ? (string) __('admin.bookings.address_private') : null)
                ->schema([
                    TextEntry::make('resident.name')->label(__('admin.bookings.fields.resident')),
                    // Masked: the full number is behind its own action, for the roles allowed.
                    TextEntry::make('resident_phone')->label(__('admin.bookings.fields.resident_phone'))
                        ->state(fn (Booking $record): ?string => $record->resident?->phone?->mask())
                        ->extraAttributes(['dir' => 'ltr'])
                        ->placeholder('—'),
                    TextEntry::make('counterpart.name')->label(__('admin.bookings.fields.counterpart'))->placeholder(__('admin.bookings.platform')),
                ]),
            Section::make(__('admin.bookings.sections.timeline'))->schema([
                RepeatableEntry::make('timeline')->label(__('admin.bookings.sections.timeline'))->hiddenLabel()->columns(6)->placeholder(__('admin.bookings.no_timeline'))->schema([
                    TextEntry::make('step')->label(__('admin.bookings.fields.step'))
                        ->state(fn (BookingEvent $record): string => self::step($record)),
                    TextEntry::make('actor_role')->label(__('admin.bookings.fields.by'))->badge()->color('gray')
                        ->formatStateUsing(fn (BookingActor $state): string => $state->label()),
                    TextEntry::make('actor.name')->label(__('admin.bookings.fields.actor'))->placeholder('—'),
                    TextEntry::make('new_scheduled_at')->label(__('admin.bookings.fields.new_time'))->dateTime(timezone: $timezone)->extraAttributes(['dir' => 'ltr'])->placeholder('—'),
                    TextEntry::make('note')->label(__('admin.bookings.fields.step_note'))->placeholder('—'),
                    TextEntry::make('created_at')->label(__('admin.bookings.fields.at'))->dateTime(timezone: $timezone)->extraAttributes(['dir' => 'ltr']),
                ]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBookings::route('/'),
            'view' => ViewBooking::route('/{record}'),
        ];
    }

    public static function subject(Booking $booking): ?string
    {
        $bookable = $booking->bookable;

        return match (true) {
            $bookable instanceof Property => $bookable->title,
            $bookable instanceof Provider => $bookable->display_name,
            default => null,
        };
    }

    private static function step(BookingEvent $event): string
    {
        if ($event->kind === BookingEventKind::Rescheduled) {
            return BookingEventKind::Rescheduled->label();
        }

        return $event->from_status instanceof BookingStatus
            ? "{$event->from_status->label()} ← {$event->to_status->label()}"
            : $event->to_status->label();
    }

    private static function statusColor(BookingStatus $status): string
    {
        return match ($status) {
            BookingStatus::Requested => 'warning',
            BookingStatus::Confirmed, BookingStatus::OnTheWay, BookingStatus::InProgress => 'info',
            BookingStatus::Completed => 'success',
            BookingStatus::Declined, BookingStatus::CancelledByResident, BookingStatus::CancelledByCounterpart, BookingStatus::NoShow => 'gray',
        };
    }

    /**
     * @param  list<BookingKind|BookingStatus>  $cases
     * @return array<string, string>
     */
    private static function options(array $cases): array
    {
        $options = [];

        foreach ($cases as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
