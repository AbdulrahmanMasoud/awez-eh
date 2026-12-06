<?php

declare(strict_types=1);

namespace App\Filament\Resources\Places\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Actions\ApprovePlace;
use App\Domains\Places\Actions\RejectPlace;
use App\Domains\Places\Actions\TakeDownPlace;
use App\Domains\Places\Models\Place;
use App\Filament\Resources\Concerns\ModeratesRecord;
use App\Filament\Resources\Places\Concerns\EditsOpeningHours;
use App\Filament\Resources\Places\PlaceResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use LogicException;

/**
 * A place's page: its pictures, numbers, hours, items, offers, owner and status history, with the
 * moves the status machine allows a moderator now, and the edit and hours buttons for whoever may
 * edit it (a place nobody owns yet).
 */
final class ViewPlace extends ViewRecord
{
    use EditsOpeningHours;
    use ModeratesRecord;

    #[\Override]
    protected static string $resource = PlaceResource::class;

    public function getSubheading(): ?string
    {
        return $this->place()->hasOwner() ? (string) __('admin.places.owned_help') : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->revealOwnerPhoneAction(),
            ...$this->moderationActions(),
            $this->editHoursAction(),
            EditAction::make(),
        ];
    }

    protected function approveContent(User $admin): void
    {
        resolve(ApprovePlace::class)->handle($this->place(), $admin);
    }

    protected function rejectContent(User $admin, string $reason): void
    {
        resolve(RejectPlace::class)->handle($this->place(), $admin, $reason);
    }

    protected function takeDownContent(User $admin, string $reason): void
    {
        resolve(TakeDownPlace::class)->handle($this->place(), $admin, $reason);
    }

    private function place(): Place
    {
        $record = $this->getRecord();

        return $record instanceof Place ? $record : throw new LogicException('This page shows places.');
    }
}
