<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Models;

use App\Domains\Conversations\Models\Conversation;
use App\Domains\Favorites\Models\Favorite;
use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\Concerns\HidesBlockedAccounts;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Policies\UsedItemPolicy;
use App\Domains\Media\Concerns\InteractsWithMediaCollections;
use App\Domains\Media\Contracts\HasMediaCollections;
use App\Domains\Media\Settings\MediaSettings;
use App\Domains\Moderation\Contracts\ModeratedContent;
use App\Domains\Moderation\Enums\ContentDeal;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Models\Concerns\FoundWhenPublished;
use App\Domains\Moderation\Models\Concerns\Moderated;
use App\Domains\Moderation\Models\Concerns\Reportable;
use App\Domains\Moderation\Support\ContentState;
use App\Domains\Promotions\Models\FeaturedPlacement;
use App\Support\Casts\MoneyCast;
use App\Support\Casts\PointCast;
use App\Support\Casts\SortsByMoney;
use App\Support\Geo\HasLocation;
use App\Support\Search\LimitsSearch;
use Database\Factories\UsedItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A second-hand item a resident sells.
 */
#[Fillable(['category', 'title', 'description', 'price', 'negotiable', 'condition', 'city_id', 'district_id', 'location'])]
#[UseFactory(UsedItemFactory::class)]
#[UsePolicy(UsedItemPolicy::class)]
final class UsedItem extends Model implements HasMediaCollections, LimitsSearch, ModeratedContent
{
    use FoundWhenPublished;

    /** @use HasFactory<UsedItemFactory> */
    use HasFactory;

    use HasLocation;
    use HasUuids;
    use HidesBlockedAccounts;
    use InteractsWithMediaCollections;
    use Moderated;
    use Reportable;
    use SortsByMoney;

    public const string PHOTOS = 'photos';

    /**
     * What the content status machine needs: an item is sold, never rented.
     */
    public function contentState(): ContentState
    {
        return new ContentState($this->status, ContentDeal::Sale, $this->changed_since_review);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return BelongsTo<District, $this>
     */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /**
     * Conversations residents opened about it.
     *
     * @return MorphMany<Conversation, $this>
     */
    public function conversations(): MorphMany
    {
        return $this->morphMany(Conversation::class, 'subject');
    }

    /**
     * @return MorphMany<Favorite, $this>
     */
    public function favorites(): MorphMany
    {
        return $this->morphMany(Favorite::class, 'favoritable');
    }

    /**
     * @return MorphMany<FeaturedPlacement, $this>
     */
    public function featuredPlacements(): MorphMany
    {
        return $this->morphMany(FeaturedPlacement::class, 'featurable');
    }

    /**
     * Whether any other row points at it: then it is archived, never deleted (DeleteAccount).
     */
    public function isPointedAt(): bool
    {
        return $this->conversations()->exists()
            || $this->favorites()->exists()
            || $this->featuredPlacements()->exists()
            || $this->reports()->exists();
    }

    public function registerMediaCollections(): void
    {
        $this->addImageCollection(self::PHOTOS);
    }

    /**
     * The share page (/u/{id}) shows its first photo.
     *
     * @return list<string>
     */
    #[\Override]
    public function shareCollections(): array
    {
        return [self::PHOTOS];
    }

    protected function collectionLimits(MediaSettings $settings): array
    {
        return [self::PHOTOS => $settings->used_item_photos];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => UsedItemCategory::class,
            'price' => MoneyCast::class,
            'negotiable' => 'boolean',
            'condition' => ItemCondition::class,
            'location' => PointCast::class,
            'views_count' => 'integer',
            'status' => ContentStatus::class,
            'changed_since_review' => 'boolean',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    protected function searchableAttributes(): array
    {
        return ['title', 'description'];
    }
}
