<?php

declare(strict_types=1);

namespace App\Filament\Review;

use App\Domains\Identity\Models\User;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Support\MediaConversions;
use App\Domains\Places\Actions\ApprovePlace;
use App\Domains\Places\Actions\RejectPlace;
use App\Domains\Places\Models\Place;
use App\Filament\Resources\Places\PlaceResource;
use App\Filament\Review\Concerns\ReviewsModeratedContent;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Places in المراجعة. A place the team entered has no owner yet and is flagged so: nobody is
 * told of its review.
 */
final readonly class PlaceReviewKind implements ReviewableKind
{
    use ReviewsModeratedContent;

    public function key(): string
    {
        return 'places';
    }

    public function label(): string
    {
        return (string) __('admin.places.plural');
    }

    protected function model(): string
    {
        return Place::class;
    }

    protected function subject(): string
    {
        return 'Place';
    }

    public function title(Model $record): string
    {
        return $this->place($record)->name;
    }

    public function thumbnail(Model $record): ?string
    {
        $place = $this->place($record);
        $photo = $place->getFirstMedia(Place::LOGO) ?? $place->getFirstMedia(Place::COVER) ?? $place->getFirstMedia(Place::PHOTOS);

        return $photo instanceof Media ? $photo->conversionUrl(MediaConversions::THUMB) : null;
    }

    public function flags(Model $record): array
    {
        return [
            ...($this->place($record)->hasOwner() ? [] : [(string) __('admin.review.flags.no_owner')]),
            ...$this->reviewFlags($record),
        ];
    }

    public function url(Model $record): string
    {
        return PlaceResource::getUrl('view', ['record' => $record]);
    }

    public function approve(Model $record, User $admin): void
    {
        resolve(ApprovePlace::class)->handle($this->place($record), $admin);
    }

    public function reject(Model $record, User $admin, string $reason): void
    {
        resolve(RejectPlace::class)->handle($this->place($record), $admin, $reason);
    }

    private function place(Model $record): Place
    {
        return $record instanceof Place ? $record : throw new LogicException('This kind reviews places.');
    }
}
