<?php

declare(strict_types=1);

namespace App\Filament\Resources\Places\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Exceptions\NotEditable;
use App\Domains\Places\Actions\EditUnownedPlace;
use App\Domains\Places\Exceptions\PlaceAlreadyOwned;
use App\Domains\Places\Models\Place;
use App\Filament\Resources\Places\Concerns\EditsOpeningHours;
use App\Filament\Resources\Places\PlaceResource;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Data entry corrects a place nobody owns yet (EditUnownedPlace), sets its week of hours, and
 * looks after its items and offers below. The page is closed for a place that has an owner
 * (PlacePolicy::update).
 */
final class EditPlace extends EditRecord
{
    use EditsOpeningHours;

    #[\Override]
    protected static string $resource = PlaceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->editHoursAction(),
            ViewAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        return $record instanceof Place ? PlaceResource::formStateOf($record) : $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $admin = Filament::auth()->user();

        if (! $admin instanceof User || ! $record instanceof Place) {
            throw new LogicException('An admin edits a place.');
        }

        try {
            return resolve(EditUnownedPlace::class)->handle($record, $admin, PlaceResource::placeFrom($data));
        } catch (PlaceAlreadyOwned|NotEditable $exception) {
            Notification::make()->danger()->title(__($exception instanceof PlaceAlreadyOwned ? 'admin.places.owned_help' : $exception->translationKey))->persistent()->send();

            throw new Halt($exception->getMessage(), $exception->getCode(), $exception);
        }
    }
}
