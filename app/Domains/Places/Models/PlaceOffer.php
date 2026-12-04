<?php

declare(strict_types=1);

namespace App\Domains\Places\Models;

use App\Domains\Media\Concerns\InteractsWithMediaCollections;
use App\Domains\Media\Contracts\HasMediaCollections;
use App\Domains\Media\Settings\MediaSettings;
use App\Domains\Places\Policies\PlaceOfferPolicy;
use Carbon\CarbonInterface;
use Database\Factories\PlaceOfferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A time-limited offer of a place, from `starts_at` to `ends_at` in UTC, with an optional photo.
 */
#[Fillable(['title', 'description', 'starts_at', 'ends_at'])]
#[UseFactory(PlaceOfferFactory::class)]
#[UsePolicy(PlaceOfferPolicy::class)]
final class PlaceOffer extends Model implements HasMediaCollections
{
    /** @use HasFactory<PlaceOfferFactory> */
    use HasFactory;

    use HasUuids;
    use InteractsWithMediaCollections;

    public const string PHOTO = 'photo';

    /**
     * Offers running at the moment: started, and not ended yet.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function runningAt(Builder $query, CarbonInterface $moment): void
    {
        $query->where('starts_at', '<=', $moment)->where('ends_at', '>', $moment);
    }

    /**
     * Offers that count toward a place's limit: running now, or still to start.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function notEndedAt(Builder $query, CarbonInterface $moment): void
    {
        $query->where('ends_at', '>', $moment);
    }

    /**
     * @return BelongsTo<Place, $this>
     */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addImageCollection(self::PHOTO)->singleFile();
    }

    protected function collectionLimits(MediaSettings $settings): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
