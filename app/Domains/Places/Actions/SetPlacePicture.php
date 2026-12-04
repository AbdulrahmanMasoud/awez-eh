<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\ArrangeCollection;
use App\Domains\Media\Contracts\HasMediaCollections;
use Illuminate\Database\Eloquent\Model;
use Spatie\LaravelData\Optional;

/**
 * The one photo of an item or an offer: left as it is, removed, or replaced by one of the
 * owner's uploads. Called by the item and offer Actions, inside their transactions.
 */
final readonly class SetPlacePicture
{
    public function __construct(private ArrangeCollection $arrangeCollection) {}

    public function handle(HasMediaCollections&Model $model, string $collection, User $by, string|Optional|null $photo): void
    {
        if ($photo instanceof Optional) {
            return;
        }

        $this->arrangeCollection->handle($model, $collection, $by, $photo === null ? [] : [$photo]);
    }
}
