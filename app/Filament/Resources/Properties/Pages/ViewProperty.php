<?php

declare(strict_types=1);

namespace App\Filament\Resources\Properties\Pages;

use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Actions\ApproveProperty;
use App\Domains\RealEstate\Actions\RejectProperty;
use App\Domains\RealEstate\Actions\RevealPropertyOwnerPhone;
use App\Domains\RealEstate\Actions\TakeDownProperty;
use App\Domains\RealEstate\Models\Property;
use App\Filament\Resources\Concerns\ModeratesRecord;
use App\Filament\Resources\Properties\PropertyResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use LogicException;

/**
 * A property's page, with the moves the status machine allows a moderator now (approve, reject,
 * take down) and "show number" for the roles allowed it.
 */
final class ViewProperty extends ViewRecord
{
    use ModeratesRecord;

    #[\Override]
    protected static string $resource = PropertyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->revealOwnerPhone(),
            ...$this->moderationActions(),
        ];
    }

    protected function approveContent(User $admin): void
    {
        resolve(ApproveProperty::class)->handle($this->property(), $admin);
    }

    protected function rejectContent(User $admin, string $reason): void
    {
        resolve(RejectProperty::class)->handle($this->property(), $admin, $reason);
    }

    protected function takeDownContent(User $admin, string $reason): void
    {
        resolve(TakeDownProperty::class)->handle($this->property(), $admin, $reason);
    }

    /**
     * The owner's full number: an account's for a resident's listing, the agreement's for a
     * brokered one (sales and super admins only). Each look is logged.
     */
    private function revealOwnerPhone(): Action
    {
        return Action::make('revealOwnerPhone')
            ->label(__('admin.users.actions.reveal_phone'))
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->authorize('revealOwnerPhone')
            ->action(function (RevealPropertyOwnerPhone $revealPropertyOwnerPhone): void {
                $phone = $revealPropertyOwnerPhone->handle($this->property(), $this->admin());

                Notification::make()
                    ->info()
                    ->title(__('admin.users.actions.revealed_phone', ['phone' => $phone?->national() ?? '—']))
                    ->persistent()
                    ->send();
            });
    }

    private function property(): Property
    {
        $record = $this->getRecord();

        return $record instanceof Property ? $record : throw new LogicException('This page shows properties.');
    }
}
