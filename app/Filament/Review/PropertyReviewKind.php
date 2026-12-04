<?php

declare(strict_types=1);

namespace App\Filament\Review;

use App\Domains\Identity\Models\User;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Support\MediaConversions;
use App\Domains\RealEstate\Actions\ApproveProperty;
use App\Domains\RealEstate\Actions\RejectProperty;
use App\Domains\RealEstate\Models\Property;
use App\Filament\Resources\Properties\PropertyResource;
use App\Filament\Review\Concerns\ReviewsModeratedContent;
use App\Support\AdminNumbers;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Properties in المراجعة.
 */
final readonly class PropertyReviewKind implements ReviewableKind
{
    use ReviewsModeratedContent;

    public function key(): string
    {
        return 'properties';
    }

    public function label(): string
    {
        return (string) __('admin.properties.plural');
    }

    protected function model(): string
    {
        return Property::class;
    }

    protected function subject(): string
    {
        return 'Property';
    }

    public function title(Model $record): string
    {
        return $this->property($record)->title;
    }

    public function price(Model $record): ?string
    {
        $price = $this->property($record)->price;

        return $price instanceof Money ? $price->formatToLocale(AdminNumbers::localeFor(app()->getLocale())) : null;
    }

    public function thumbnail(Model $record): ?string
    {
        $photo = $this->property($record)->getFirstMedia(Property::PHOTOS);

        return $photo instanceof Media ? $photo->conversionUrl(MediaConversions::THUMB) : null;
    }

    public function flags(Model $record): array
    {
        return [
            ...($this->property($record)->brokered ? [(string) __('admin.review.flags.brokered')] : []),
            ...$this->reviewFlags($record),
        ];
    }

    public function url(Model $record): string
    {
        return PropertyResource::getUrl('view', ['record' => $record]);
    }

    public function approve(Model $record, User $admin): void
    {
        resolve(ApproveProperty::class)->handle($this->property($record), $admin);
    }

    public function reject(Model $record, User $admin, string $reason): void
    {
        resolve(RejectProperty::class)->handle($this->property($record), $admin, $reason);
    }

    private function property(Model $record): Property
    {
        return $record instanceof Property ? $record : throw new LogicException('This kind reviews properties.');
    }
}
