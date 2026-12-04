<?php

declare(strict_types=1);

namespace App\Filament\Resources\Places\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Actions\AddPlace;
use App\Filament\Resources\Places\PlaceResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Data entry adds a place: it has no owner and waits for review (AddPlace). After saving, the
 * edit page takes its hours, items and offers.
 */
final class CreatePlace extends CreateRecord
{
    #[\Override]
    protected static string $resource = PlaceResource::class;

    #[\Override]
    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return (string) __('admin.places.create');
    }

    public function getSubheading(): string
    {
        return (string) __('admin.places.pending_help');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $admin = Filament::auth()->user();

        if (! $admin instanceof User) {
            throw new LogicException('An admin is signed in.');
        }

        return resolve(AddPlace::class)->handle($admin, PlaceResource::placeFrom($data));
    }

    protected function getRedirectUrl(): string
    {
        return PlaceResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
