<?php

declare(strict_types=1);

namespace App\Domains\CityGuide\Models;

use App\Domains\Geography\Models\City;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Concerns\InteractsWithMediaCollections;
use App\Domains\Media\Contracts\HasMediaCollections;
use App\Domains\Media\Settings\MediaSettings;
use App\Support\Search\LimitsSearch;
use App\Support\Search\SearchableText;
use Database\Factories\NewsItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * City news, written by admins.
 */
#[Fillable(['title', 'body', 'is_published', 'published_at'])]
#[UseFactory(NewsItemFactory::class)]
final class NewsItem extends Model implements HasMediaCollections, LimitsSearch
{
    /** @use HasFactory<NewsItemFactory> */
    use HasFactory;

    use HasUuids;
    use InteractsWithMediaCollections;
    use SearchableText;

    /** Only what an admin published is found. */
    public function shouldBeSearchable(): bool
    {
        return $this->is_published;
    }

    /**
     * @param  Builder<covariant Model>  $query
     */
    public function limitSearch(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_published'), true);
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * The admin who wrote it.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function registerMediaCollections(): void
    {
        $this->addImageCollection('image')->singleFile();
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
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    protected function searchableAttributes(): array
    {
        return ['title', 'body'];
    }
}
