<?php

declare(strict_types=1);

namespace App\Filament\Resources\Providers;

use App\Domains\Reviews\Models\Review;
use App\Domains\Services\Enums\PriceUnit;
use App\Domains\Services\Enums\ProviderBadge;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\ProviderPrice;
use App\Domains\Services\Support\ProviderRating;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Providers\Pages\ListProviders;
use App\Filament\Resources\Providers\Pages\ViewProvider;
use App\Filament\Support\MediaFields;
use App\Filament\Support\ModerationFields;
use App\Support\AdminNumbers;
use BackedEnum;
use Brick\Money\Money;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use UnitEnum;

/**
 * الصنايعية under المحتوى: every craftsman's profile, its page with photos, prices, the pin, the
 * owner, the verification request, the status history and the moves allowed now. Admins never
 * edit a craftsman's text: a moderator who wants a change rejects with a reason.
 */
final class ProviderResource extends Resource
{
    private const int METERS_PER_KILOMETER = 1000;

    private const int SECONDS_PER_MINUTE = 60;

    #[\Override]
    protected static ?string $model = Provider::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Content;

    #[\Override]
    protected static ?int $navigationSort = 2;

    #[\Override]
    protected static ?string $recordTitleAttribute = 'display_name';

    public static function getModelLabel(): string
    {
        return (string) __('admin.providers.label');
    }

    public static function getPluralModelLabel(): string
    {
        return (string) __('admin.providers.plural');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['media', 'user', 'district', 'trades']))
            ->columns([
                MediaFields::column(Provider::AVATAR)->label(__('admin.providers.fields.avatar')),
                TextColumn::make('display_name')->label(__('admin.providers.fields.display_name'))->limit(40)->wrap(),
                TextColumn::make('trades.name_ar')->label(__('admin.providers.fields.trades'))->badge()->color('gray'),
                TextColumn::make('district.name_ar')->label(__('admin.providers.fields.district')),
                TextColumn::make('user.name')->label(__('admin.providers.fields.owner')),
                self::verificationColumn(),
                ModerationFields::statusColumn(),
                // Newest first by id: UUID v7 keys are time-ordered (DECISIONS 53).
                TextColumn::make('created_at')->label(__('admin.fields.created_at'))->since()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('id', $direction === 'asc' ? 'asc' : 'desc')),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('trade')->label(__('admin.providers.fields.trades'))->relationship('trades', 'name_ar')->multiple()->preload(),
                SelectFilter::make('district')->label(__('admin.providers.fields.district'))->relationship('district', 'name_ar'),
                SelectFilter::make('verification')->label(__('admin.providers.fields.verification'))->options(self::verificationOptions()),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $zone = Config::string('awez.display_timezone');

        return $schema->components([
            Section::make(__('admin.providers.sections.photos'))->columns(4)->schema([
                MediaFields::entry(Provider::AVATAR)->label(__('admin.providers.fields.avatar'))->placeholder('—'),
                MediaFields::entry(Provider::WORK)->label(__('admin.providers.fields.work_photos'))->placeholder(__('admin.providers.no_photos'))->columnSpan(3),
            ])->columnSpanFull(),
            Section::make(__('admin.providers.sections.details'))->columns(3)->schema([
                TextEntry::make('display_name')->label(__('admin.providers.fields.display_name')),
                TextEntry::make('trades.name_ar')->label(__('admin.providers.fields.trades'))->badge()->color('gray'),
                TextEntry::make('district.name_ar')->label(__('admin.providers.fields.district')),
                TextEntry::make('service_radius_m')->label(__('admin.providers.fields.service_radius'))
                    ->formatStateUsing(fn (int $state): string => (string) __('admin.providers.kilometers', ['count' => intdiv($state, self::METERS_PER_KILOMETER)])),
                TextEntry::make('years_experience')->label(__('admin.providers.fields.years_experience'))->placeholder('—'),
                TextEntry::make('rating')->label(__('admin.providers.fields.rating'))
                    ->state(fn (Provider $record): ?string => self::rating($record))
                    ->extraAttributes(['dir' => 'ltr'])
                    ->placeholder(__('admin.providers.no_reviews')),
                TextEntry::make('jobs_done')->label(__('admin.providers.fields.jobs_done'))->numeric(),
                TextEntry::make('badges')->label(__('admin.providers.fields.badges'))->badge()->color('success')
                    ->state(fn (Provider $record): array => array_map(static fn (string $badge): string => ProviderBadge::from($badge)->label(), $record->badgeNames()))
                    ->placeholder('—'),
                TextEntry::make('answer_seconds_median')->label(__('admin.providers.fields.answer_time'))
                    ->formatStateUsing(fn (int $state): string => (string) __('admin.providers.minutes', ['count' => intdiv($state, self::SECONDS_PER_MINUTE)]))
                    ->placeholder('—'),
                TextEntry::make('bio')->label(__('admin.providers.fields.bio'))->placeholder('—')->columnSpanFull(),
            ]),
            Section::make(__('admin.providers.sections.prices'))->schema([
                RepeatableEntry::make('prices')
                    ->hiddenLabel()
                    ->schema([
                        TextEntry::make('label')->hiddenLabel(),
                        TextEntry::make('price')->hiddenLabel()->state(fn (ProviderPrice $record): string => self::priceRange($record))->extraAttributes(['dir' => 'ltr']),
                        TextEntry::make('unit')->hiddenLabel()->formatStateUsing(fn (PriceUnit $state): string => (string) __("services.units.{$state->value}")),
                    ])
                    ->columns(3)
                    ->placeholder(__('admin.providers.no_prices')),
            ]),
            Section::make(__('admin.providers.sections.reviews'))->schema([
                RepeatableEntry::make('latestReviews')
                    ->hiddenLabel()
                    ->schema([
                        TextEntry::make('rating')->hiddenLabel()->badge()->color(fn (int $state): string => $state >= 4 ? 'success' : ($state === 3 ? 'gray' : 'danger')),
                        TextEntry::make('reviewer.name')->hiddenLabel(),
                        TextEntry::make('comment')->hiddenLabel()->placeholder('—')
                            ->helperText(fn (Review $record): ?string => $record->is_hidden ? (string) __('admin.reviews.fields.is_hidden') : null),
                        TextEntry::make('created_at')->hiddenLabel()->dateTime(timezone: $zone)->extraAttributes(['dir' => 'ltr']),
                    ])
                    ->columns(4)
                    ->placeholder(__('admin.providers.no_reviews')),
            ]),
            Section::make(__('admin.providers.sections.location'))->columns(2)->schema([
                TextEntry::make('latitude')->label(__('admin.fields.latitude'))->state(fn (Provider $record): ?float => $record->location?->latitude),
                TextEntry::make('longitude')->label(__('admin.fields.longitude'))->state(fn (Provider $record): ?float => $record->location?->longitude),
            ]),
            Section::make(__('admin.providers.sections.owner'))->columns(2)->schema([
                TextEntry::make('user.name')->label(__('admin.providers.fields.owner')),
                // Masked everywhere; the full number only through "show number", logged.
                TextEntry::make('owner_phone')
                    ->label(__('admin.providers.fields.owner_phone'))
                    ->state(fn (Provider $record): ?string => $record->user?->phone?->mask())
                    // A number reads left to right inside Arabic text.
                    ->extraAttributes(['dir' => 'ltr'])
                    ->placeholder('—'),
            ]),
            Section::make(__('admin.providers.sections.verification'))->columns(3)->schema([
                TextEntry::make('verification')
                    ->label(__('admin.providers.fields.verification'))
                    ->badge()
                    ->formatStateUsing(fn (ProviderVerification $state): string => self::verificationLabel($state))
                    ->color(fn (ProviderVerification $state): string => self::verificationColor($state)),
                TextEntry::make('verification_requested_at')->label(__('admin.providers.fields.verification_requested_at'))->dateTime(timezone: $zone)->placeholder('—'),
                TextEntry::make('verification_decided_at')->label(__('admin.providers.fields.verification_decided_at'))->dateTime(timezone: $zone)->placeholder('—'),
                TextEntry::make('verificationReviewer.name')->label(__('admin.providers.fields.verification_decided_by'))->placeholder('—'),
                TextEntry::make('verification_rejection_reason')->label(__('admin.content.fields.rejection_reason'))->placeholder('—'),
                TextEntry::make('verification_documents_count')
                    ->label(__('admin.providers.fields.verification_documents'))
                    ->state(fn (Provider $record): int => $record->getMedia(Provider::VERIFICATION_DOCUMENTS)->count())
                    ->helperText(__('admin.providers.verification_documents_help')),
            ]),
            Section::make(__('admin.content.sections.status'))->columns(3)->schema([
                ModerationFields::statusEntry(),
                ...ModerationFields::reviewEntries(),
            ]),
            ModerationFields::historySection(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProviders::route('/'),
            'view' => ViewProvider::route('/{record}'),
        ];
    }

    public static function verificationLabel(ProviderVerification $verification): string
    {
        return (string) __("services.verification.{$verification->value}");
    }

    private static function verificationColumn(): TextColumn
    {
        return TextColumn::make('verification')
            ->label(__('admin.providers.fields.verification'))
            ->badge()
            ->formatStateUsing(fn (ProviderVerification $state): string => self::verificationLabel($state))
            ->color(fn (ProviderVerification $state): string => self::verificationColor($state));
    }

    private static function verificationColor(ProviderVerification $verification): string
    {
        return match ($verification) {
            ProviderVerification::Pending => 'warning',
            ProviderVerification::Verified => 'success',
            ProviderVerification::Rejected => 'danger',
            ProviderVerification::Unverified => 'gray',
        };
    }

    /**
     * @return array<string, string>
     */
    private static function verificationOptions(): array
    {
        $options = [];

        foreach (ProviderVerification::cases() as $verification) {
            $options[$verification->value] = self::verificationLabel($verification);
        }

        return $options;
    }

    /** "4.6 (23)": the plain average and how many reviews, or null before the first. */
    private static function rating(Provider $provider): ?string
    {
        $average = ProviderRating::average($provider->rating_sum, $provider->rating_count);

        return $average === null ? null : "{$average} ({$provider->rating_count})";
    }

    private static function priceRange(ProviderPrice $price): string
    {
        $money = fn (Money $amount): string => $amount->formatToLocale(AdminNumbers::localeFor(app()->getLocale()));
        $from = $price->price_from;
        $to = $price->price_to;

        return match (true) {
            $from instanceof Money && $to instanceof Money => $money($from).' – '.$money($to),
            $from instanceof Money => $money($from),
            $to instanceof Money => $money($to),
            default => '—',
        };
    }
}
