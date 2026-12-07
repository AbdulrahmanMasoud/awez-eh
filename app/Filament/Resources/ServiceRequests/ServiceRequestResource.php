<?php

declare(strict_types=1);

namespace App\Filament\Resources\ServiceRequests;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\ServiceRequests\Pages\ListServiceRequests;
use App\Filament\Resources\ServiceRequests\Pages\ViewServiceRequest;
use App\Filament\Support\MediaFields;
use App\Support\AdminNumbers;
use BackedEnum;
use Brick\Money\Money;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * الطلبات under النشاط: every request residents wrote, with who it was shown to and who
 * answered. Requests are not reviewed before they show, so this is where an admin closes one
 * that abuses the app. The sales team sees the real-estate requests only, and answers them as
 * the platform. Admins never write or edit a resident's request.
 */
final class ServiceRequestResource extends Resource
{
    private const int BODY_LIMIT = 70;

    #[\Override]
    protected static ?string $model = ServiceRequest::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Activity;

    #[\Override]
    protected static ?int $navigationSort = 1;

    #[\Override]
    protected static ?string $slug = 'requests';

    public static function getModelLabel(): string
    {
        return (string) __('admin.requests.label');
    }

    public static function getPluralModelLabel(): string
    {
        return (string) __('admin.requests.plural');
    }

    /**
     * The sales team's view: real-estate requests only, unless the admin may list every request.
     *
     * @return Builder<ServiceRequest>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = ServiceRequest::query();

        return self::seesEveryRequest() ? $query : $query->where('area', RequestArea::RealEstate);
    }

    public static function seesEveryRequest(): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User && $admin->mayAdminister(AdminPermissions::for('ViewAny', 'ServiceRequest'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['user', 'district', 'trade', 'placeCategory'])->withCount('matches'))
            ->columns([
                TextColumn::make('body')->label(__('admin.requests.fields.body'))->limit(self::BODY_LIMIT)->wrap(),
                TextColumn::make('area')->label(__('admin.requests.fields.area'))->badge()->color('info')
                    ->formatStateUsing(fn (RequestArea $state): string => $state->label()),
                TextColumn::make('status')->label(__('admin.requests.fields.status'))->badge()
                    ->state(fn (ServiceRequest $record): RequestStatus => self::status($record))
                    ->formatStateUsing(fn (RequestStatus $state): string => $state->label())
                    ->color(fn (RequestStatus $state): string => $state === RequestStatus::Open ? 'success' : 'gray'),
                TextColumn::make('district.name_ar')->label(__('admin.requests.fields.district'))->placeholder('—'),
                TextColumn::make('user.name')->label(__('admin.requests.fields.requester')),
                TextColumn::make('matches_count')->label(__('admin.requests.fields.matches_count'))->numeric(),
                TextColumn::make('replies_count')->label(__('admin.requests.fields.replies_count'))->numeric(),
                // Newest first by id: UUID v7 keys are time-ordered (DECISIONS 53).
                TextColumn::make('created_at')->label(__('admin.fields.created_at'))->since()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('id', $direction === 'asc' ? 'asc' : 'desc')),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('area')->label(__('admin.requests.fields.area'))->options(self::areaOptions())
                    ->visible(fn (): bool => self::seesEveryRequest()),
                SelectFilter::make('status')->label(__('admin.requests.fields.status'))->options(self::statusOptions()),
                SelectFilter::make('district')->label(__('admin.requests.fields.district'))->relationship('district', 'name_ar'),
                TernaryFilter::make('has_replies')->label(__('admin.requests.filters.has_replies'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where('replies_count', '>', 0),
                        false: fn (Builder $query): Builder => $query->where('replies_count', 0),
                    ),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin.requests.sections.request'))->columns(3)->schema([
                TextEntry::make('area')->label(__('admin.requests.fields.area'))->badge()->color('info')
                    ->formatStateUsing(fn (RequestArea $state): string => $state->label()),
                TextEntry::make('status')->label(__('admin.requests.fields.status'))->badge()
                    ->state(fn (ServiceRequest $record): RequestStatus => self::status($record))
                    ->formatStateUsing(fn (RequestStatus $state): string => $state->label())
                    ->color(fn (RequestStatus $state): string => $state === RequestStatus::Open ? 'success' : 'gray'),
                TextEntry::make('wanted')->label(__('admin.requests.fields.wanted'))
                    ->state(fn (ServiceRequest $record): ?string => $record->trade->name_ar ?? $record->placeCategory?->name_ar)
                    ->placeholder('—'),
                TextEntry::make('body')->label(__('admin.requests.fields.body'))->columnSpanFull(),
                TextEntry::make('budget')->label(__('admin.requests.fields.budget'))
                    ->state(fn (ServiceRequest $record): ?string => self::money($record->budget))
                    // Money reads left to right inside Arabic text.
                    ->extraAttributes(['dir' => 'ltr'])
                    ->placeholder('—'),
                TextEntry::make('district.name_ar')->label(__('admin.requests.fields.district'))->placeholder('—'),
                TextEntry::make('pin')->label(__('admin.requests.fields.pin'))
                    ->state(fn (ServiceRequest $record): ?string => $record->location === null ? null : "{$record->location->latitude}, {$record->location->longitude}")
                    ->extraAttributes(['dir' => 'ltr'])
                    ->placeholder(__('admin.requests.no_pin')),
                TextEntry::make('created_at')->label(__('admin.fields.created_at'))->dateTime()->extraAttributes(['dir' => 'ltr']),
                TextEntry::make('expires_at')->label(__('admin.requests.fields.expires_at'))->dateTime()->extraAttributes(['dir' => 'ltr']),
                TextEntry::make('views_count')->label(__('admin.requests.fields.views_count'))->numeric(),
                MediaFields::entry(ServiceRequest::PHOTOS)->label(__('admin.requests.fields.photos'))->placeholder(__('admin.requests.no_photos'))->columnSpanFull(),
            ]),
            Section::make(__('admin.requests.sections.requester'))->columns(2)->schema([
                TextEntry::make('user.name')->label(__('admin.requests.fields.requester')),
                // Masked: the full number is on the account's own page, for the roles allowed.
                TextEntry::make('requester_phone')->label(__('admin.requests.fields.requester_phone'))
                    ->state(fn (ServiceRequest $record): ?string => $record->user?->phone?->mask())
                    ->extraAttributes(['dir' => 'ltr'])
                    ->placeholder('—'),
            ]),
            Section::make(__('admin.requests.sections.matches'))->description(__('admin.requests.matches_help'))->schema([
                RepeatableEntry::make('matches')->label(__('admin.requests.sections.matches'))->hiddenLabel()->columns(4)->placeholder(__('admin.requests.no_matches'))->schema([
                    TextEntry::make('user.name')->label(__('admin.requests.fields.matched_account')),
                    TextEntry::make('reason')->label(__('admin.requests.fields.match_reason'))
                        ->state(fn (RequestMatch $record): string => $record->reason->label()),
                    TextEntry::make('matched_at')->label(__('admin.requests.fields.matched_at'))->since(),
                    TextEntry::make('seen_at')->label(__('admin.requests.fields.seen_at'))->since()->placeholder(__('admin.requests.not_seen')),
                ]),
            ]),
            Section::make(__('admin.requests.sections.replies'))->schema([
                RepeatableEntry::make('replies')->label(__('admin.requests.sections.replies'))->hiddenLabel()->columns(4)->placeholder(__('admin.requests.no_replies'))->schema([
                    TextEntry::make('user.name')->label(__('admin.requests.fields.replier')),
                    TextEntry::make('body')->label(__('admin.requests.fields.reply'))->columnSpan(2),
                    TextEntry::make('offered_price')->label(__('admin.requests.fields.offered_price'))
                        ->state(fn (RequestReply $record): ?string => self::money($record->offered_price))
                        ->extraAttributes(['dir' => 'ltr'])
                        ->placeholder('—'),
                ]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServiceRequests::route('/'),
            'view' => ViewServiceRequest::route('/{record}'),
        ];
    }

    /** A request past its expiry reads as expired even before the hourly job says so. */
    public static function status(ServiceRequest $request): RequestStatus
    {
        return $request->status === RequestStatus::Open && ! $request->isOpen() ? RequestStatus::Expired : $request->status;
    }

    private static function money(?Money $amount): ?string
    {
        return $amount instanceof Money ? $amount->formatToLocale(AdminNumbers::localeFor(app()->getLocale())) : null;
    }

    /**
     * @return array<string, string>
     */
    private static function areaOptions(): array
    {
        $options = [];

        foreach (RequestArea::cases() as $area) {
            $options[$area->value] = $area->label();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        $options = [];

        foreach (RequestStatus::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }
}
