<?php

declare(strict_types=1);

namespace App\Filament\Resources\Places\RelationManagers\Concerns;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Models\Place;
use App\Exceptions\DomainException;
use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Exceptions\Halt;
use LogicException;

/**
 * What the items' and the offers' managers of a place share: they write through the Places
 * domain's Actions as the signed-in admin, and a refusal of the domain (a limit, a closed place)
 * is shown as a notice instead of an error page. They are writable only on the edit page, which
 * opens only for a place nobody owns yet.
 *
 * @phpstan-require-extends RelationManager
 */
trait ManagesPlaceContent
{
    protected function place(): Place
    {
        $place = $this->getOwnerRecord();

        return $place instanceof Place ? $place : throw new LogicException('Items and offers belong to a place.');
    }

    protected function admin(): User
    {
        $admin = Filament::auth()->user();

        return $admin instanceof User ? $admin : throw new LogicException('An admin is signed in.');
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $write
     * @return TResult
     */
    protected function attempt(Closure $write): mixed
    {
        try {
            return $write();
        } catch (DomainException $exception) {
            Notification::make()->danger()->title(__($exception->translationKey))->send();

            throw new Halt($exception->getMessage(), $exception->getCode(), $exception);
        }
    }
}
