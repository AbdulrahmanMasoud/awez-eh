<?php

declare(strict_types=1);

namespace App\Filament\Resources\Places;

use App\Domains\Places\Models\OpeningHour;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\Places\Support\OpeningHoursCalculator;
use App\Exceptions\InvalidPhoneNumber;
use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Resources\Places\Pages\CreatePlace;
use App\Filament\Resources\Places\Pages\EditPlace;
use App\Filament\Resources\Places\Pages\ListPlaces;
use App\Filament\Resources\Places\Pages\ViewPlace;
use App\Filament\Resources\Places\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\Places\RelationManagers\OffersRelationManager;
use App\Filament\Support\MediaFields;
use App\Filament\Support\ModerationFields;
use App\Support\Geo\Point;
use App\Support\PhoneNumber;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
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
use UnitEnum;

/**
 * الأماكن under المحتوى: restaurants, shops and pharmacies. Data entry adds places and corrects
 * the ones nobody owns yet, with their hours, items and offers; moderators approve, reject and
 * take down; a place entered here waits for review like any other (invariant 9). Once a place has
 * an owner, its details are the owner's: admins no longer edit them (DECISIONS 117).
 */
final class PlaceResource extends Resource
{
    private const int MAX_NAME = 120;

    private const int MAX_DESCRIPTION = 2000;

    private const int MAX_NOTE = 255;

    #[\Override]
    protected static ?string $model = Place::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Content;

    #[\Override]
    protected static ?int $navigationSort = 3;

    #[\Override]
    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return (string) __('admin.places.label');
    }

    public static function getPluralModelLabel(): string
    {
        return (string) __('admin.places.plural');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['media', 'user', 'district', 'category']))
            ->columns([
                MediaFields::column(Place::LOGO)->label(__('admin.places.fields.logo')),
                TextColumn::make('name')->label(__('admin.places.fields.name'))->limit(40)->wrap()->searchable(),
                TextColumn::make('category.name_ar')->label(__('admin.places.fields.category'))->badge()->color('gray'),
                TextColumn::make('district.name_ar')->label(__('admin.places.fields.district')),
                TextColumn::make('user.name')->label(__('admin.places.fields.owner'))->placeholder(__('admin.places.no_owner')),
                IconColumn::make('delivers')->label(__('admin.places.fields.delivers'))->boolean(),
                ModerationFields::statusColumn(),
                // Newest first by id: UUID v7 keys are time-ordered (DECISIONS 53).
                TextColumn::make('created_at')->label(__('admin.fields.created_at'))->since()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('id', $direction === 'asc' ? 'asc' : 'desc')),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('category')
                    ->label(__('admin.places.fields.category'))
                    ->options(fn (): array => self::categoryOptions())
                    // A parent category includes its subcategories, as in the app.
                    ->query(fn (Builder $query, array $data): Builder => is_string($data['value'] ?? null) && $data['value'] !== ''
                        ? $query->whereIn('place_category_id', PlaceCategory::query()->where('id', $data['value'])->orWhere('parent_id', $data['value'])->select('id'))
                        : $query),
                SelectFilter::make('district')->label(__('admin.places.fields.district'))->relationship('district', 'name_ar'),
                TernaryFilter::make('has_owner')->label(__('admin.places.fields.has_owner'))->nullable()->attribute('user_id'),
                Filter::make('open_now')
                    ->label(__('admin.places.open_now'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereIn('id', Place::query()->openNow(CarbonImmutable::now())->select('id'))),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin.places.sections.photos'))->columns(4)->schema([
                MediaFields::entry(Place::LOGO)->label(__('admin.places.fields.logo'))->placeholder('—'),
                MediaFields::entry(Place::COVER)->label(__('admin.places.fields.cover'))->placeholder('—'),
                MediaFields::entry(Place::PHOTOS)->label(__('admin.places.fields.photos'))->placeholder(__('admin.places.no_photos'))->columnSpan(2),
            ])->columnSpanFull(),
            Section::make(__('admin.places.sections.details'))->columns(3)->schema([
                TextEntry::make('name')->label(__('admin.places.fields.name')),
                TextEntry::make('category.name_ar')->label(__('admin.places.fields.category'))->badge()->color('gray'),
                TextEntry::make('district.name_ar')->label(__('admin.places.fields.district')),
                TextEntry::make('address_note')->label(__('admin.places.fields.address_note'))->placeholder('—'),
                IconEntry::make('delivers')->label(__('admin.places.fields.delivers'))->boolean(),
                TextEntry::make('description')->label(__('admin.places.fields.description'))->placeholder('—')->columnSpanFull(),
            ]),
            // The place's own public numbers, shown to everyone in the app: not masked here either.
            Section::make(__('admin.places.sections.contact'))->columns(2)->schema([
                TextEntry::make('phone')->label(__('admin.places.fields.phone'))
                    ->state(fn (Place $record): ?string => $record->phone?->national())
                    ->extraAttributes(['dir' => 'ltr'])->placeholder('—'),
                TextEntry::make('whatsapp')->label(__('admin.places.fields.whatsapp'))
                    ->state(fn (Place $record): ?string => $record->whatsapp?->national())
                    ->extraAttributes(['dir' => 'ltr'])->placeholder('—'),
            ]),
            Section::make(__('admin.places.sections.hours'))->columns(2)->schema([
                TextEntry::make('opening')->label(__('admin.places.fields.opening'))
                    ->state(fn (Place $record): ?string => self::openingLabel($record))
                    ->badge()
                    ->color(fn (Place $record): string => self::isOpenNow($record) ? 'success' : 'gray')
                    ->placeholder(__('admin.places.no_hours')),
                TextEntry::make('week')->label(__('admin.places.fields.hours'))
                    ->state(fn (Place $record): array => self::weekLines($record))
                    ->listWithLineBreaks()
                    // Times read left to right inside Arabic text.
                    ->extraAttributes(['dir' => 'ltr'])
                    ->placeholder(__('admin.places.no_hours')),
            ]),
            Section::make(__('admin.places.sections.location'))->columns(2)->schema([
                TextEntry::make('latitude')->label(__('admin.fields.latitude'))->state(fn (Place $record): ?float => $record->location?->latitude),
                TextEntry::make('longitude')->label(__('admin.fields.longitude'))->state(fn (Place $record): ?float => $record->location?->longitude),
            ]),
            Section::make(__('admin.places.sections.owner'))->columns(2)->schema([
                TextEntry::make('user.name')->label(__('admin.places.fields.owner'))->placeholder(__('admin.places.no_owner')),
                // The owner's own number, not the place's: masked everywhere; the full number only
                // through "show number", logged.
                TextEntry::make('owner_phone')
                    ->label(__('admin.places.fields.owner_phone'))
                    ->state(fn (Place $record): ?string => $record->user?->phone?->mask())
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

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin.places.sections.details'))->columns(3)->schema([
                TextInput::make('name')->label(__('admin.places.fields.name'))->required()->minLength(2)->maxLength(self::MAX_NAME)->columnSpan(2),
                Select::make('place_category_id')->label(__('admin.places.fields.category'))->options(fn (): array => self::categoryOptions())->required()->searchable(),
                Textarea::make('description')->label(__('admin.places.fields.description'))->maxLength(self::MAX_DESCRIPTION)->rows(3)->columnSpanFull(),
                Select::make('district_id')->label(__('admin.places.fields.district'))->relationship('district', 'name_ar')->required()->preload(),
                TextInput::make('address_note')->label(__('admin.places.fields.address_note'))->maxLength(self::MAX_NOTE)->columnSpan(2),
                Toggle::make('delivers')->label(__('admin.places.fields.delivers')),
            ]),
            Section::make(__('admin.places.sections.contact'))->columns(2)->schema([
                TextInput::make('phone')->label(__('admin.places.fields.phone'))->tel()->rule(fn (): Closure => self::phoneRule(landlines: true)),
                TextInput::make('whatsapp')->label(__('admin.places.fields.whatsapp'))->tel()->rule(fn (): Closure => self::phoneRule(landlines: false)),
            ]),
            Section::make(__('admin.places.sections.location'))->schema([
                Grid::make(2)->schema([
                    TextInput::make('latitude')->label(__('admin.fields.latitude'))->numeric()->minValue(-90)->maxValue(90)->required(),
                    TextInput::make('longitude')->label(__('admin.fields.longitude'))->numeric()->minValue(-180)->maxValue(180)->required(),
                ]),
            ]),
            Section::make(__('admin.places.sections.photos'))->columns(2)->schema([
                MediaFields::images(Place::LOGO)->label(__('admin.places.fields.logo')),
                MediaFields::images(Place::COVER)->label(__('admin.places.fields.cover')),
                MediaFields::images(Place::PHOTOS)->label(__('admin.places.fields.photos'))->columnSpanFull(),
            ]),
        ]);
    }

    /**
     * The place's own columns from the form's state.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function placeFrom(array $data): array
    {
        $string = fn (string $key): ?string => is_scalar($data[$key] ?? null) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;
        $phone = $string('phone');
        $whatsapp = $string('whatsapp');

        return [
            'name' => (string) $string('name'),
            'description' => $string('description'),
            'place_category_id' => $string('place_category_id'),
            'district_id' => $string('district_id'),
            'address_note' => $string('address_note'),
            'phone' => $phone === null ? null : PhoneNumber::fromMobileOrLandline($phone),
            'whatsapp' => $whatsapp === null ? null : PhoneNumber::from($whatsapp),
            'delivers' => (bool) ($data['delivers'] ?? false),
            'location' => new Point((float) $string('latitude'), (float) $string('longitude')),
        ];
    }

    /**
     * The form's state from a place: numbers as people type them, the pin as two fields.
     *
     * @return array<string, mixed>
     */
    public static function formStateOf(Place $place): array
    {
        return [
            'name' => $place->name,
            'description' => $place->description,
            'place_category_id' => $place->place_category_id,
            'district_id' => $place->district_id,
            'address_note' => $place->address_note,
            'phone' => $place->phone?->national(),
            'whatsapp' => $place->whatsapp?->national(),
            'delivers' => $place->delivers,
            'latitude' => $place->location?->latitude,
            'longitude' => $place->location?->longitude,
        ];
    }

    public static function getRelations(): array
    {
        return [ItemsRelationManager::class, OffersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlaces::route('/'),
            'create' => CreatePlace::route('/create'),
            'view' => ViewPlace::route('/{record}'),
            'edit' => EditPlace::route('/{record}/edit'),
        ];
    }

    /**
     * The active categories, a subcategory written after its parent.
     *
     * @return array<string, string>
     */
    public static function categoryOptions(): array
    {
        $options = [];
        $categories = PlaceCategory::query()->with('parent')->orderBy('sort_order')->get();

        foreach ($categories as $category) {
            $parent = $category->parent;
            $options[$category->id] = $parent instanceof PlaceCategory ? "{$parent->name_ar} / {$category->name_ar}" : $category->name_ar;
        }

        asort($options);

        return $options;
    }

    private static function isOpenNow(Place $place): bool
    {
        return new OpeningHoursCalculator(Config::string('awez.display_timezone'))->isOpenAt($place->openingHours, CarbonImmutable::now());
    }

    private static function openingLabel(Place $place): ?string
    {
        if ($place->openingHours->isEmpty()) {
            return null;
        }

        return (string) __(self::isOpenNow($place) ? 'admin.places.open_now' : 'admin.places.closed_now');
    }

    /**
     * One line per weekday that has shifts: "الجمعة: 10:00 – 15:00، 17:00 – 23:00".
     *
     * @return list<string>
     */
    private static function weekLines(Place $place): array
    {
        $lines = [];

        foreach ($place->openingHours->groupBy('weekday') as $weekday => $shifts) {
            $times = $shifts->map(fn (OpeningHour $hour): string => (string) __('admin.places.hours.shift', ['from' => substr($hour->opens_at, 0, 5), 'to' => substr($hour->closes_at, 0, 5)]))->implode('، ');
            $lines[] = __("places.weekdays.{$weekday}").': '.$times;
        }

        return $lines;
    }

    private static function phoneRule(bool $landlines): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($landlines): void {
            if (! is_string($value) || trim($value) === '') {
                return;
            }

            try {
                $landlines ? PhoneNumber::fromMobileOrLandline($value) : PhoneNumber::from($value);
            } catch (InvalidPhoneNumber) {
                $fail((string) __($landlines ? 'places.validation.phone' : 'places.validation.whatsapp'));
            }
        };
    }
}
