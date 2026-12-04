<?php

declare(strict_types=1);

namespace App\Filament\Resources\Places\RelationManagers;

use App\Domains\Places\Actions\CreatePlaceItem;
use App\Domains\Places\Actions\DeletePlaceItem;
use App\Domains\Places\Actions\UpdatePlaceItem;
use App\Domains\Places\Data\PlaceItemData;
use App\Domains\Places\Models\PlaceItem;
use App\Filament\Resources\Places\RelationManagers\Concerns\ManagesPlaceContent;
use App\Filament\Support\MediaFields;
use App\Support\AdminNumbers;
use Brick\Money\Money;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\LaravelData\Optional;

/**
 * الأصناف on a place's page: its menu or shelf, in the owner's order. Data entry adds, edits and
 * deletes them on the edit page of a place nobody owns yet, through the same Actions the owner's
 * API uses.
 */
final class ItemsRelationManager extends RelationManager
{
    use ManagesPlaceContent;

    private const string CURRENCY = 'EGP';

    #[\Override]
    protected static string $relationship = 'items';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return (string) __('admin.places.items.plural');
    }

    public static function getModelLabel(): string
    {
        return (string) __('admin.places.items.label');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('admin.places.items.name'))->required()->maxLength(120),
            TextInput::make('section')->label(__('admin.places.items.section'))->maxLength(60),
            TextInput::make('price')->label(__('admin.places.items.price'))->numeric()->minValue(1)->step('0.01')->suffix(__('admin.places.currency')),
            Toggle::make('is_available')->label(__('admin.places.items.is_available'))->default(true),
            Textarea::make('description')->label(__('admin.places.items.description'))->maxLength(500)->rows(2)->columnSpanFull(),
            MediaFields::images(PlaceItem::PHOTO)->label(__('admin.places.items.photo'))->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            // The policy asks each row's place whether it has an owner.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['media', 'place']))
            ->recordTitleAttribute('name')
            ->columns([
                MediaFields::column(PlaceItem::PHOTO)->label(__('admin.places.items.photo')),
                TextColumn::make('name')->label(__('admin.places.items.name'))->wrap(),
                TextColumn::make('section')->label(__('admin.places.items.section'))->placeholder('—'),
                TextColumn::make('price')->label(__('admin.places.items.price'))
                    ->state(fn (PlaceItem $record): ?string => $record->price?->formatToLocale(AdminNumbers::localeFor(app()->getLocale())))
                    ->placeholder(__('admin.places.ask_price')),
                IconColumn::make('is_available')->label(__('admin.places.items.is_available'))->boolean(),
            ])
            ->headerActions([
                CreateAction::make()->using(fn (array $data): PlaceItem => $this->attempt(
                    fn (): PlaceItem => resolve(CreatePlaceItem::class)->handle($this->place(), $this->admin(), $this->itemFrom($data)),
                )),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(function (array $data, PlaceItem $record): array {
                        $data['price'] = $record->price instanceof Money ? (string) $record->price->getAmount() : null;

                        return $data;
                    })
                    ->using(fn (PlaceItem $record, array $data): PlaceItem => $this->attempt(
                        fn (): PlaceItem => resolve(UpdatePlaceItem::class)->handle($record, $this->admin(), $this->itemFrom($data)),
                    )),
                DeleteAction::make()->using(function (PlaceItem $record): bool {
                    resolve(DeletePlaceItem::class)->handle($record, $this->admin());

                    return true;
                }),
            ]);
    }

    /**
     * The photo is left to the form's own field, which stores it through AddImage.
     *
     * @param  array<array-key, mixed>  $data
     */
    private function itemFrom(array $data): PlaceItemData
    {
        $text = fn (string $key): ?string => is_scalar($data[$key] ?? null) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;
        $price = $text('price');

        return new PlaceItemData(
            name: (string) $text('name'),
            description: $text('description'),
            section: $text('section'),
            price: $price === null ? null : Money::of($price, self::CURRENCY),
            isAvailable: (bool) ($data['is_available'] ?? true),
            photo: Optional::create(),
        );
    }
}
