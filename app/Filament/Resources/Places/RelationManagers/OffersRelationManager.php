<?php

declare(strict_types=1);

namespace App\Filament\Resources\Places\RelationManagers;

use App\Domains\Places\Actions\CreatePlaceOffer;
use App\Domains\Places\Actions\DeletePlaceOffer;
use App\Domains\Places\Actions\UpdatePlaceOffer;
use App\Domains\Places\Data\PlaceOfferData;
use App\Domains\Places\Models\PlaceOffer;
use App\Filament\Resources\Places\RelationManagers\Concerns\ManagesPlaceContent;
use App\Filament\Support\MediaFields;
use Carbon\CarbonImmutable;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use Spatie\LaravelData\Optional;

/**
 * العروض on a place's page: every offer, newest first, with whether it runs now. Data entry adds,
 * edits and deletes them on the edit page of a place nobody owns yet, through the same Actions
 * the owner's API uses, limit included. Times are typed and shown in Cairo time, stored in UTC.
 */
final class OffersRelationManager extends RelationManager
{
    use ManagesPlaceContent;

    #[\Override]
    protected static string $relationship = 'offers';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return (string) __('admin.places.offers.plural');
    }

    public static function getModelLabel(): string
    {
        return (string) __('admin.places.offers.label');
    }

    public function form(Schema $schema): Schema
    {
        $zone = Config::string('awez.display_timezone');

        return $schema->components([
            TextInput::make('title')->label(__('admin.places.offers.title'))->required()->minLength(2)->maxLength(120)->columnSpanFull(),
            DateTimePicker::make('starts_at')->label(__('admin.places.offers.starts_at'))->timezone($zone)->seconds(false)->required(),
            DateTimePicker::make('ends_at')->label(__('admin.places.offers.ends_at'))->timezone($zone)->seconds(false)->required()->after('starts_at'),
            Textarea::make('description')->label(__('admin.places.offers.description'))->maxLength(1000)->rows(2)->columnSpanFull(),
            MediaFields::images(PlaceOffer::PHOTO)->label(__('admin.places.offers.photo'))->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        $zone = Config::string('awez.display_timezone');

        return $table
            // The policy asks each row's place whether it has an owner.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['media', 'place'])->orderByDesc('starts_at'))
            ->recordTitleAttribute('title')
            ->columns([
                MediaFields::column(PlaceOffer::PHOTO)->label(__('admin.places.offers.photo')),
                TextColumn::make('title')->label(__('admin.places.offers.title'))->wrap(),
                TextColumn::make('starts_at')->label(__('admin.places.offers.starts_at'))->dateTime(timezone: $zone),
                TextColumn::make('ends_at')->label(__('admin.places.offers.ends_at'))->dateTime(timezone: $zone),
                IconColumn::make('running')->label(__('admin.places.offers.running'))->boolean()
                    ->state(fn (PlaceOffer $record): bool => $record->starts_at <= CarbonImmutable::now() && $record->ends_at > CarbonImmutable::now()),
            ])
            ->headerActions([
                CreateAction::make()->using(fn (array $data): PlaceOffer => $this->attempt(
                    fn (): PlaceOffer => resolve(CreatePlaceOffer::class)->handle($this->place(), $this->admin(), $this->offerFrom($data)),
                )),
            ])
            ->recordActions([
                EditAction::make()->using(fn (PlaceOffer $record, array $data): PlaceOffer => $this->attempt(
                    fn (): PlaceOffer => resolve(UpdatePlaceOffer::class)->handle($record, $this->admin(), $this->offerFrom($data)),
                )),
                DeleteAction::make()->using(function (PlaceOffer $record): bool {
                    resolve(DeletePlaceOffer::class)->handle($record, $this->admin());

                    return true;
                }),
            ]);
    }

    /**
     * The photo is left to the form's own field, which stores it through AddImage. The pickers
     * give their times in UTC already.
     *
     * @param  array<array-key, mixed>  $data
     */
    private function offerFrom(array $data): PlaceOfferData
    {
        $text = fn (string $key): ?string => is_scalar($data[$key] ?? null) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;

        return new PlaceOfferData(
            title: (string) $text('title'),
            description: $text('description'),
            startsAt: CarbonImmutable::parse((string) $text('starts_at'), 'UTC'),
            endsAt: CarbonImmutable::parse((string) $text('ends_at'), 'UTC'),
            photo: Optional::create(),
        );
    }
}
