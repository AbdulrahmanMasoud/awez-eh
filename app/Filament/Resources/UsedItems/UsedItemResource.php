<?php

declare(strict_types=1);

namespace App\Filament\Resources\UsedItems;

use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Models\UsedItem;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\UsedItems\Pages\ListUsedItems;
use App\Filament\Resources\UsedItems\Pages\ViewUsedItem;
use App\Filament\Support\MediaFields;
use App\Filament\Support\ModerationFields;
use App\Support\AdminNumbers;
use BackedEnum;
use Brick\Money\Money;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * المستعمل under المحتوى: every used item, its page with photos, the pin, the seller, the status
 * history and the moves allowed now. Admins never edit a resident's item: a moderator who wants a
 * change rejects with a reason.
 */
final class UsedItemResource extends Resource
{
    #[\Override]
    protected static ?string $model = UsedItem::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Content;

    #[\Override]
    protected static ?int $navigationSort = 5;

    #[\Override]
    protected static ?string $recordTitleAttribute = 'title';

    public static function getModelLabel(): string
    {
        return (string) __('admin.used_items.label');
    }

    public static function getPluralModelLabel(): string
    {
        return (string) __('admin.used_items.plural');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['media', 'user', 'district']))
            ->columns([
                MediaFields::column(UsedItem::PHOTOS)->label(__('admin.used_items.fields.photos')),
                TextColumn::make('title')->label(__('admin.used_items.fields.title'))->limit(40)->wrap(),
                TextColumn::make('category')->label(__('admin.used_items.fields.category'))->badge()->color('info')
                    ->formatStateUsing(fn (UsedItemCategory $state): string => $state->label()),
                TextColumn::make('price')->label(__('admin.used_items.fields.price'))
                    ->state(fn (UsedItem $record): ?string => self::price($record))
                    // Money reads left to right inside Arabic text.
                    ->extraAttributes(['dir' => 'ltr']),
                IconColumn::make('negotiable')->label(__('admin.used_items.fields.negotiable'))->boolean(),
                TextColumn::make('condition')->label(__('admin.used_items.fields.condition'))
                    ->formatStateUsing(fn (ItemCondition $state): string => $state->label()),
                TextColumn::make('district.name_ar')->label(__('admin.used_items.fields.district')),
                TextColumn::make('user.name')->label(__('admin.used_items.fields.seller')),
                ModerationFields::statusColumn(),
                // Newest first by id: UUID v7 keys are time-ordered (DECISIONS 53).
                TextColumn::make('created_at')->label(__('admin.fields.created_at'))->since()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('id', $direction === 'asc' ? 'asc' : 'desc')),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('category')->label(__('admin.used_items.fields.category'))->options(self::categoryOptions())->multiple(),
                SelectFilter::make('condition')->label(__('admin.used_items.fields.condition'))->options(self::conditionOptions()),
                SelectFilter::make('district')->label(__('admin.used_items.fields.district'))->relationship('district', 'name_ar'),
                TernaryFilter::make('negotiable')->label(__('admin.used_items.fields.negotiable')),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin.used_items.sections.photos'))->schema([
                MediaFields::entry(UsedItem::PHOTOS)->hiddenLabel()->placeholder(__('admin.used_items.no_photos')),
            ])->columnSpanFull(),
            Section::make(__('admin.used_items.sections.details'))->columns(3)->schema([
                TextEntry::make('title')->label(__('admin.used_items.fields.title')),
                TextEntry::make('category')->label(__('admin.used_items.fields.category'))->badge()->color('info')
                    ->formatStateUsing(fn (UsedItemCategory $state): string => $state->label()),
                TextEntry::make('condition')->label(__('admin.used_items.fields.condition'))
                    ->formatStateUsing(fn (ItemCondition $state): string => $state->label()),
                TextEntry::make('price')->label(__('admin.used_items.fields.price'))
                    ->state(fn (UsedItem $record): ?string => self::price($record))
                    ->extraAttributes(['dir' => 'ltr']),
                IconEntry::make('negotiable')->label(__('admin.used_items.fields.negotiable'))->boolean(),
                TextEntry::make('views_count')->label(__('admin.used_items.fields.views_count'))->numeric(),
                TextEntry::make('district.name_ar')->label(__('admin.used_items.fields.district')),
                TextEntry::make('description')->label(__('admin.used_items.fields.description'))->columnSpanFull(),
            ]),
            Section::make(__('admin.used_items.sections.location'))->columns(2)->schema([
                TextEntry::make('latitude')->label(__('admin.fields.latitude'))->state(fn (UsedItem $record): ?float => $record->location?->latitude)->placeholder(__('admin.used_items.no_pin')),
                TextEntry::make('longitude')->label(__('admin.fields.longitude'))->state(fn (UsedItem $record): ?float => $record->location?->longitude)->placeholder('—'),
            ]),
            Section::make(__('admin.used_items.sections.seller'))->columns(2)->schema([
                TextEntry::make('user.name')->label(__('admin.used_items.fields.seller')),
                // Masked everywhere; the full number only through "show number", logged.
                TextEntry::make('seller_phone')
                    ->label(__('admin.used_items.fields.seller_phone'))
                    ->state(fn (UsedItem $record): ?string => $record->user?->phone?->mask())
                    // A number reads left to right inside Arabic text.
                    ->extraAttributes(['dir' => 'ltr'])
                    ->placeholder('—'),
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
            'index' => ListUsedItems::route('/'),
            'view' => ViewUsedItem::route('/{record}'),
        ];
    }

    private static function price(UsedItem $item): ?string
    {
        $price = $item->price;

        return $price instanceof Money ? $price->formatToLocale(AdminNumbers::localeFor(app()->getLocale())) : null;
    }

    /**
     * @return array<string, string>
     */
    private static function categoryOptions(): array
    {
        $options = [];

        foreach (UsedItemCategory::cases() as $category) {
            $options[$category->value] = $category->label();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function conditionOptions(): array
    {
        $options = [];

        foreach (ItemCondition::cases() as $condition) {
            $options[$condition->value] = $condition->label();
        }

        return $options;
    }
}
